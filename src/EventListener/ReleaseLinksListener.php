<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\AbstractProspect;
use App\Entity\Meeting;
use App\Entity\Service;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;

/**
 * Empties the links that must not keep a record from being deleted: who created or changed something (a user leaves),
 * and the contact or service a visitor's request was about. Their columns have no ON DELETE rule, and adding one
 * means rebuilding every table. Any other link without a rule still refuses the deletion, e.g. a client with invoices.
 */
#[AsDoctrineListener(event: Events::onFlush)]
final class ReleaseLinksListener
{
    public function onFlush(OnFlushEventArgs $args): void
    {
        $em = $args->getObjectManager();
        foreach ($em->getUnitOfWork()->getScheduledEntityDeletions() as $entity) {
            match (true) {
                $entity instanceof User => $this->releaseUser($em, $entity),
                $entity instanceof AbstractProspect => $this->releaseMeetings($em, 'prospect', $entity),
                $entity instanceof Service => $this->releaseMeetings($em, 'service', $entity),
                default => null,
            };
        }
    }

    /** Saved with the deletion: when it is refused, the requests keep their link. */
    private function releaseMeetings(EntityManagerInterface $em, string $field, AbstractProspect|Service $deleted): void
    {
        $uow = $em->getUnitOfWork();
        foreach ($em->getRepository(Meeting::class)->findBy([$field => $deleted]) as $meeting) {
            if ($uow->isScheduledForDelete($meeting)) {
                continue;
            }
            $field === 'prospect' ? $meeting->setProspect(null) : $meeting->setService(null);
            $uow->recomputeSingleEntityChangeSet($em->getClassMetadata($meeting::class), $meeting);
        }
    }

    /** Asks the database which columns there are, so tables kept from modules that are gone are covered too. */
    private function releaseUser(EntityManagerInterface $em, User $user): void
    {
        $connection = $em->getConnection();
        if (!$connection->getDatabasePlatform() instanceof SQLitePlatform) {
            return;
        }
        /** @var list<array{table_name: string, column_name: string}> $links */
        $links = $connection->fetchAllAssociative(<<<'SQL'
            SELECT m.name AS table_name, k."from" AS column_name
            FROM sqlite_master AS m JOIN pragma_foreign_key_list(m.name) AS k
            WHERE m.type = 'table' AND k."table" = 'user' AND k."from" IN ('created_by_id', 'modified_by_id')
            SQL);
        foreach ($links as $link) {
            $column = $connection->quoteSingleIdentifier($link['column_name']);
            $connection->executeStatement(\sprintf('UPDATE %1$s SET %2$s = NULL WHERE %2$s = ?', $connection->quoteSingleIdentifier($link['table_name']), $column), [$user->getId()]);
        }
    }
}
