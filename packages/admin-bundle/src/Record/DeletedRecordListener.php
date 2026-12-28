<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Record;

use AjroudSoftwares\AdminBundle\Resource\ResourceRegistry;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Event\PostRemoveEventArgs;

/**
 * Deletes what the modules keep about a record together with it, in the same transaction: its states, its history, the
 * changes that wait, unsaved text. A new record with the same id would otherwise inherit them.
 *
 * @internal
 */
#[AsDoctrineListener('onFlush')]
#[AsDoctrineListener('postRemove')]
final class DeletedRecordListener
{
    /** @var \WeakMap<object, string> ids, which Doctrine clears from the records it deletes */
    private \WeakMap $ids;

    /**
     * @param list<string> $tables with the columns "admin" and "record"
     * @param bool         $states also the states by language, which are kept by class
     */
    public function __construct(private readonly ResourceRegistry $registry, private readonly EntityManagerInterface $manager, private readonly array $tables, private readonly bool $states)
    {
        $this->ids = new \WeakMap();
    }

    public function onFlush(OnFlushEventArgs $event): void
    {
        $manager = $event->getObjectManager();
        foreach ($manager->getUnitOfWork()->getScheduledEntityDeletions() as $record) {
            $ids = array_values($manager->getClassMetadata($record::class)->getIdentifierValues($record));
            if (\count($ids) === 1 && (\is_scalar($ids[0]) || $ids[0] instanceof \Stringable)) {
                $this->ids[$record] = (string) $ids[0];
            }
        }
    }

    public function postRemove(PostRemoveEventArgs $event): void
    {
        $record = $event->getObject();
        $id = $this->ids[$record] ?? null;
        $admins = $id !== null ? $this->registry->namesFor($record::class) : [];
        if ($admins === []) {
            return;
        }
        $connection = $this->manager->getConnection();
        foreach ($this->tables as $table) {
            $connection->executeStatement("DELETE FROM $table WHERE record = ? AND admin IN (?)", [$id, $admins], [1 => ArrayParameterType::STRING]);
        }
        if ($this->states) {
            $connection->executeStatement('DELETE FROM admin_language_state WHERE record = ? AND entity = ?', [$id, $event->getObjectManager()->getClassMetadata($record::class)->rootEntityName]);
        }
    }
}
