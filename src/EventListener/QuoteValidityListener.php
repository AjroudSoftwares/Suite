<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\BillingSettings;
use App\Entity\Quote;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\PrePersistEventArgs;
use Doctrine\ORM\Events;

/**
 * New quotes stand for the days of Paramètres → Billing (30 unless changed; 0 = no date), however they are created
 * (admin, API, import, from a deal). A quote saved with its own validity date keeps it.
 */
#[AsDoctrineListener(event: Events::prePersist)]
final class QuoteValidityListener
{
    public function prePersist(PrePersistEventArgs $args): void
    {
        $quote = $args->getObject();
        if (!$quote instanceof Quote || $quote->getValidUntil() !== null) {
            return;
        }
        $settings = $args->getObjectManager()->getRepository(BillingSettings::class)->findOneBy([]);
        $days = $settings?->getQuoteValidityDays() ?? BillingSettings::DEFAULT_QUOTE_VALIDITY;
        if ($days > 0) {
            $quote->setValidUntil(new DateTimeImmutable(\sprintf('today +%d days', $days)));
        }
    }
}
