<?php

declare(strict_types=1);

namespace App\Service\Purchases;

use App\Entity\Expense;
use App\Entity\PurchaseOrder;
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
     * Adds the ordered quantities of stock-tracked products to the stock. Once per order.
     *
     * @return int how many stock movements were created
     */
    public function receive(PurchaseOrder $order): int
    {
        if ($order->isReceived()) {
            throw new \LogicException(\sprintf('%s was already received.', $order->getReference()));
        }
        $today = $this->clock->now()->setTime(0, 0);
        $movements = 0;
        foreach ($order->getLines() as $line) {
            $product = $line->getProduct();
            if ($product?->isStockTracked() === true) {
                $this->em->persist((new StockMovement())->setProduct($product)->setQuantity($line->getQuantity())->setReason('purchase')->setReference($order->getReference())->setDate($today));
                ++$movements;
            }
        }
        $order->receive($today);
        $this->em->flush();

        return $movements;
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
