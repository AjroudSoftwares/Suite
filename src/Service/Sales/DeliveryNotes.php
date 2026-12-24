<?php

declare(strict_types=1);

namespace App\Service\Sales;

use App\Entity\AbstractQuote;
use App\Entity\DeliveryNote;
use App\Entity\DeliveryNoteLine;
use App\Entity\StockMovement;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

/** Delivery notes: made from a quote or an invoice with what is still to deliver, then delivered (stock out). */
final readonly class DeliveryNotes
{
    public function __construct(private EntityManagerInterface $em, private ClockInterface $clock)
    {
    }

    /**
     * A draft delivery note with the document's lines, less what other delivery notes of that document already hold,
     * so a second note carries the rest (partial deliveries). Null when everything is on delivery notes already.
     */
    public function fromDocument(AbstractQuote $document): ?DeliveryNote
    {
        $taken = $this->taken($document);
        $note = (new DeliveryNote())->setProspect($document->getProspect())->setDocument($document)->setDate($this->clock->now()->setTime(0, 0));
        foreach ($document->getLines() as $line) {
            $key = self::key($line->getProduct()?->getId(), $line->getDescription());
            $left = round($line->getQuantity() - ($taken[$key] ?? 0), 3);
            $taken[$key] = max(0, ($taken[$key] ?? 0) - $line->getQuantity());
            if ($left <= 0) {
                continue;
            }
            $note->addLine((new DeliveryNoteLine())
                ->setProduct($line->getProduct())
                ->setDescription($line->getDescription())
                ->setQuantity($left)
                ->setUnit($line->getUnit())
                ->setPosition($line->getPosition()));
        }
        if ($note->getLines()->isEmpty()) {
            return null;
        }
        $this->em->persist($note);
        $this->em->flush();

        return $note;
    }

    /**
     * Marks the note delivered today and takes its stock-tracked products out of the stock (reason "sale"), once.
     *
     * @return int how many stock movements were created
     */
    public function deliver(DeliveryNote $note): int
    {
        if ($note->isDelivered()) {
            throw new \LogicException(\sprintf('%s was already delivered.', $note->getReference()));
        }
        $today = $this->clock->now()->setTime(0, 0);
        $movements = 0;
        foreach ($note->getLines() as $line) {
            $product = $line->getProduct();
            if ($product?->isStockTracked() === true && $line->getQuantity() > 0) {
                $this->em->persist((new StockMovement())->setProduct($product)->setQuantity(-$line->getQuantity())->setReason('sale')->setReference($note->getReference())->setDate($today));
                ++$movements;
            }
        }
        $note->setDeliveredAt($today);
        $this->em->flush();

        return $movements;
    }

    /** @return array<string, float> quantities already on delivery notes of the document, by product or description */
    private function taken(AbstractQuote $document): array
    {
        /** @var list<DeliveryNoteLine> $lines */
        $lines = $this->em->createQuery('SELECT l, n FROM ' . DeliveryNoteLine::class . ' l JOIN l.deliveryNote n WHERE n.document = :document')
            ->setParameter('document', $document->getId(), 'ulid')
            ->getResult();
        $taken = [];
        foreach ($lines as $line) {
            $key = self::key($line->getProduct()?->getId(), $line->getDescription());
            $taken[$key] = ($taken[$key] ?? 0) + $line->getQuantity();
        }

        return $taken;
    }

    private static function key(?int $product, ?string $description): string
    {
        return $product !== null ? 'p' . $product : 'd' . mb_strtolower(trim((string) $description));
    }
}
