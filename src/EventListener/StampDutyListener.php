<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\BillingSettings;
use App\Entity\Invoice;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\PrePersistEventArgs;
use Doctrine\ORM\Events;

/**
 * New invoices in the currency of Paramètres → Billing get its stamp duty, however they are created (admin, API,
 * import, recurring, from a quote). An invoice saved with its own amount, 0 included, keeps it.
 */
#[AsDoctrineListener(event: Events::prePersist)]
final class StampDutyListener
{
    public function prePersist(PrePersistEventArgs $args): void
    {
        $invoice = $args->getObject();
        if (!$invoice instanceof Invoice || $invoice->getStampDuty() !== null) {
            return;
        }
        $settings = $args->getObjectManager()->getRepository(BillingSettings::class)->findOneBy([]);
        if ($settings !== null && $settings->getStampDuty() > 0 && $settings->getStampCurrency() === strtoupper((string) $invoice->getDevise())) {
            $invoice->setStampDuty($settings->getStampDuty());
        }
    }
}
