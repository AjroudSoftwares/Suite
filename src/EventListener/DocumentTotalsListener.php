<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\AbstractQuote;
use App\Entity\DocumentLine;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;
use Doctrine\ORM\PersistentCollection;

/**
 * Keeps a quote's or an invoice's amount equal to the sum of its lines, whatever changed them (admin form, line
 * dialog, data API, AI agents), so lists, filters, totals and the API keep reading one column. A document without
 * lines keeps the amount typed in. Only documents whose lines are loaded or changed are looked at, so saving a
 * document never queries the lines table for nothing.
 */
#[AsDoctrineListener(event: Events::onFlush)]
final class DocumentTotalsListener
{
    public function onFlush(OnFlushEventArgs $args): void
    {
        $em = $args->getObjectManager();
        $uow = $em->getUnitOfWork();
        $removed = [];
        $inserted = [];
        /** @var array<int, array{AbstractQuote, bool}> $documents document, whether one of its lines changed */
        $documents = [];
        $touch = static function (?AbstractQuote $document, bool $byLine) use (&$documents): void {
            if ($document !== null) {
                $id = spl_object_id($document);
                $documents[$id] = [$document, $byLine || ($documents[$id][1] ?? false)];
            }
        };
        foreach ($uow->getScheduledEntityDeletions() as $entity) {
            if ($entity instanceof DocumentLine) {
                $removed[spl_object_id($entity)] = true;
                $touch($entity->getDocument(), true);
            }
        }
        foreach ($uow->getScheduledEntityInsertions() as $entity) {
            if ($entity instanceof DocumentLine) {
                $inserted[] = $entity;
            }
        }
        foreach ([...$uow->getScheduledEntityInsertions(), ...$uow->getScheduledEntityUpdates()] as $entity) {
            match (true) {
                $entity instanceof DocumentLine => $touch($entity->getDocument(), true),
                $entity instanceof AbstractQuote => $touch($entity, false),
                default => null,
            };
        }
        foreach ($uow->getScheduledCollectionUpdates() as $collection) {
            $owner = $collection->getOwner();
            if ($owner instanceof AbstractQuote && $collection->getMapping()->fieldName === 'lines') {
                $touch($owner, true);
            }
        }

        foreach ($documents as [$document, $byLine]) {
            $lines = $document->getLines();
            // Saving a document whose lines nobody loaded or changed: nothing to add up (and no query).
            if ($uow->isScheduledForDelete($document) || (!$byLine && $lines instanceof PersistentCollection && !$lines->isInitialized())) {
                continue;
            }
            $kept = [];
            // A line added from its own form (the line dialog) is not in the document's collection yet.
            foreach ([...$lines->toArray(), ...array_filter($inserted, static fn (DocumentLine $line): bool => $line->getDocument() === $document)] as $line) {
                if (!isset($removed[spl_object_id($line)])) {
                    $kept[spl_object_id($line)] = $line;
                }
            }
            if ($kept === []) {
                continue;
            }
            $total = round(array_sum(array_map(static fn (DocumentLine $line): float => $line->getTotal(), $kept)), 2);
            if ($document->getAmount() !== $total) {
                $document->setAmount($total);
                $uow->recomputeSingleEntityChangeSet($em->getClassMetadata($document::class), $document);
            }
        }
    }
}
