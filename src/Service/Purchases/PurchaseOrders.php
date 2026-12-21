<?php

declare(strict_types=1);

namespace App\Service\Purchases;

use App\Entity\Expense;
use App\Entity\PurchaseOrder;
use App\Entity\PurchaseOrderLine;
use App\Entity\StockMovement;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

/** What happens to a purchase order after it is sent: the goods arrive, then the supplier's invoice. */
final readonly class PurchaseOrders
{
    public function __construct(private EntityManagerInterface $em, private ClockInterface $clock)
    {
    }

    /**
     * Records what arrived and adds the stock-tracked products to the stock. Never more than what is still expected, so
     * pressing twice counts once. The order is received once nothing more is expected.
     *
     * @param array<int, float>|null $quantities what arrived, by line id; null: everything still expected
     *
     * @return int how many stock movements were created
     */
    public function receive(PurchaseOrder $order, ?array $quantities = null): int
    {
        if ($order->isReceived()) {
            throw new \LogicException(\sprintf('%s was already received.', $order->getReference()));
        }
        $today = $this->clock->now()->setTime(0, 0);
        $movements = 0;
        foreach ($order->getLines() as $line) {
            $arrived = $quantities === null ? $line->getRemaining() : min($line->getRemaining(), max(0, $quantities[(int) $line->getId()] ?? 0));
            if ($arrived <= 0) {
                continue;
            }
            $line->setReceived(round($line->getReceived() + $arrived, 3));
            $product = $line->getProduct();
            if ($product?->isStockTracked() === true) {
                $this->em->persist((new StockMovement())->setProduct($product)->setQuantity($arrived)->setReason('purchase')->setReference($order->getReference())->setDate($today));
                ++$movements;
            }
        }
        if (!$order->getLines()->exists(static fn (int $i, PurchaseOrderLine $line): bool => $line->getRemaining() > 0)) {
            $order->complete($today);
        } elseif ($order->hasReceipts()) {
            $order->setStatus('partial');
        }
        $this->em->flush();

        return $movements;
    }

    /** Cancels an order nothing arrived for; otherwise closes it, the rest is not expected any more. */
    public function cancel(PurchaseOrder $order): void
    {
        if ($order->hasReceipts()) {
            $order->complete($this->clock->now()->setTime(0, 0));
        } else {
            $order->setStatus('cancelled');
        }
        $this->em->flush();
    }

    /** The supplier's invoice as an expense with the order's amounts, to complete with its number and photo. */
    public function recordInvoice(PurchaseOrder $order): Expense
    {
        if ($order->getExpense() !== null) {
            return $order->getExpense();
        }
        $expense = (new Expense())
            ->setSupplier($order->getSupplier())
            ->setDate($this->clock->now()->setTime(0, 0))
            ->setAmount($order->getAmount())
            ->setTva($order->getTva())
            ->setCurrency($order->getCurrency())
            ->setNotes($order->getReference());
        $this->em->persist($expense);
        $order->setExpense($expense);
        $this->em->flush();

        return $expense;
    }
}
