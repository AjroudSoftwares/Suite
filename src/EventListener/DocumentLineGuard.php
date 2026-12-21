<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\AbstractQuote;
use App\Entity\Admin;
use App\Entity\CreditNote;
use App\Entity\DocumentLine;
use App\Entity\Invoice;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * Lines of quotes, invoices and credit notes share one admin, so its access level says nothing about the document:
 * whoever may not change the document may not change its lines either (ajroud_admin.access). Administrators skip it.
 */
#[AsDoctrineListener(event: Events::onFlush, priority: 100)]
final readonly class DocumentLineGuard
{
    public function __construct(private Security $security)
    {
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        $uow = $args->getObjectManager()->getUnitOfWork();
        $lines = array_filter(
            [...$uow->getScheduledEntityInsertions(), ...$uow->getScheduledEntityUpdates(), ...$uow->getScheduledEntityDeletions()],
            static fn (object $entity): bool => $entity instanceof DocumentLine,
        );
        if ($lines === [] || !$this->security->getUser() instanceof Admin || $this->security->isGranted('ROLE_ADMIN')) {
            return;
        }
        foreach ($lines as $line) {
            foreach ([$line->getDocument(), $uow->getOriginalEntityData($line)['document'] ?? null] as $document) {
                if ($document instanceof AbstractQuote && !$this->security->isGranted(self::attribute($document))) {
                    throw new AccessDeniedException(\sprintf('The lines of %s cannot be changed with this role.', $document->getReference()));
                }
            }
        }
    }

    private static function attribute(AbstractQuote $document): string
    {
        return match (true) {
            $document instanceof Invoice => 'ADMIN_INVOICE_EDIT',
            $document instanceof CreditNote => 'ADMIN_CREDIT_NOTE_EDIT',
            default => 'ADMIN_QUOTE_EDIT',
        };
    }
}
