<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Accounting\MainCurrency;
use App\Entity\HasCurrency;
use App\Entity\PurchaseOrderLine;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\PrePersistEventArgs;
use Doctrine\ORM\Event\PreUpdateEventArgs;
use Doctrine\ORM\Events;

/**
 * Records saved without a currency (data API, imports, code) get the main one, before StampDutyListener reads it.
 * Purchase order lines without a price take the product's, which is in the main currency: not on an order in another.
 */
#[AsDoctrineListener(event: Events::prePersist, priority: 10)]
#[AsDoctrineListener(event: Events::preUpdate)]
final readonly class MainCurrencyListener
{
    public function __construct(private MainCurrency $currency)
    {
    }

    public function prePersist(PrePersistEventArgs $args): void
    {
        $this->complete($args->getObject());
    }

    public function preUpdate(PreUpdateEventArgs $args): void
    {
        $this->complete($args->getObject());
    }

    private function complete(object $record): void
    {
        if ($record instanceof HasCurrency) {
            $this->currency->applyTo($record);
        } elseif ($record instanceof PurchaseOrderLine) {
            $this->price($record);
        }
    }

    private function price(PurchaseOrderLine $line): void
    {
        if ($line->getUnitPrice() !== null || $line->getProduct() === null) {
            return;
        }
        $order = $line->getPurchaseOrder();
        if ($order !== null && $this->currency->applyTo($order)->getCurrency() === $this->currency->get()) {
            $line->setUnitPrice($line->getProduct()->getPurchasePrice());
        }
    }
}
