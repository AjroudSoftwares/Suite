<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Upload;

use AjroudSoftwares\AdminBundle\Field\Field;
use AjroudSoftwares\AdminBundle\Field\FieldType;
use AjroudSoftwares\AdminBundle\Media\MediaLibrary;
use AjroudSoftwares\AdminBundle\Publishing\RevisionStore;
use AjroudSoftwares\AdminBundle\Resource\ResourceRegistry;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Log\LoggerInterface;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;

/**
 * Deletes the stored files of image fields once no record needs them. A file is deleted only after the database
 * change succeeded, and only when no record of any admin, nor a version kept in its history, nor the media library, still uses it. A storage error is logged and never fails the
 * request: the record is already saved or deleted.
 */
final readonly class RecordFiles
{
    public function __construct(
        private ResourceRegistry $registry,
        private ManagerRegistry $doctrine,
        private FileStorage $storage,
        private PropertyAccessorInterface $properties,
        private LoggerInterface $logger,
        private ?RevisionStore $revisions = null,
        private ?MediaLibrary $library = null,
    ) {
    }

    /**
     * Flushes, then deletes the files of the records this flush deleted (those passed to $manager->remove() and the
     * ones Doctrine removes with them). Call it instead of $manager->flush() when your own code deletes records.
     */
    public function flushDeletions(EntityManagerInterface $manager): void
    {
        $files = [];
        foreach ($manager->getUnitOfWork()->getScheduledEntityDeletions() as $record) {
            array_push($files, ...$this->of($record), ...$this->ofHistory($manager, $record));
        }
        $manager->flush();
        $this->deleteUnused($files);
    }

    /**
     * Deletes the files no record uses any more; call it after the change is saved.
     *
     * @param list<string> $values what FileStorage::store() returned
     */
    public function deleteUnused(array $values): void
    {
        foreach (array_unique($values) as $value) {
            try {
                if (!$this->isUsed($value)) {
                    $this->storage->delete($value);
                }
            } catch (\Throwable $e) {
                $this->logFailure($value, $e);
            }
        }
    }

    /**
     * Deletes files stored for a change that was not saved.
     *
     * @internal
     *
     * @param list<string> $values
     */
    public function discard(array $values): void
    {
        foreach ($values as $value) {
            try {
                $this->storage->delete($value);
            } catch (\Throwable $e) {
                $this->logFailure($value, $e);
            }
        }
    }

    /** @return list<string> the files of a record, from the image fields of the admins of its class */
    private function of(object $record): array
    {
        $files = [];
        foreach ($this->imageFields($record::class) as [, $name]) {
            $value = $this->properties->isReadable($record, $name) ? $this->properties->getValue($record, $name) : null;
            if (\is_string($value) && $value !== '') {
                $files[] = $value;
            }
        }

        return $files;
    }

    /** @return list<string> files of the old versions of a record, deleted with it */
    private function ofHistory(EntityManagerInterface $manager, object $record): array
    {
        $id = array_values($manager->getClassMetadata($record::class)->getIdentifierValues($record))[0] ?? null;
        if ($this->revisions === null || !(\is_scalar($id) || $id instanceof \Stringable)) {
            return [];
        }

        return $this->revisions->filesOf($this->registry->namesFor($record::class), (string) $id);
    }

    private function isUsed(string $value): bool
    {
        return $this->library?->of($value) !== null || $this->isUsedByRecords($value);
    }

    /**
     * Looks at every row, also those hidden by a Doctrine filter (a soft-deleted record can come back), and at old
     * versions; not at the media library.
     *
     * @internal
     */
    public function isUsedByRecords(string $value): bool
    {
        if ($this->revisions?->needsFile($value) === true) {
            return true; // an old version can still be restored
        }
        foreach ($this->imageFields() as [$entity, $name]) {
            $manager = $this->doctrine->getManagerForClass($entity);
            if (!$manager instanceof EntityManagerInterface) {
                continue;
            }
            $filters = $manager->getFilters();
            $suspended = array_keys($filters->getEnabledFilters());
            array_walk($suspended, static fn (string $filter) => $filters->suspend($filter));
            try {
                $count = $manager->createQueryBuilder()->select('COUNT(r)')->from($entity, 'r')
                    ->where(\sprintf('r.%s = :file', $name))->setParameter('file', $value)->getQuery()->getSingleScalarResult();
            } finally {
                array_walk($suspended, static fn (string $filter) => $filters->restore($filter));
            }
            if (is_numeric($count) && $count > 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * @internal
     *
     * @return list<string> properties of the image fields of one admin
     */
    public function columnsOf(string $admin): array
    {
        $entity = $this->registry->all()[$admin]->entity;
        $columns = array_filter($this->registry->get($admin)->fields, fn (Field $field): bool => $field->type === FieldType::Image && !$field->hasPath() && $this->registry->classMetadata($entity)->hasField($field->name));

        return array_values(array_map(static fn (Field $field): string => $field->name, $columns));
    }

    /**
     * Columns holding files: the image fields of every admin, or of the admins of one class.
     *
     * @param class-string|null $class
     *
     * @return array<string, array{class-string, string}> entity class and property
     */
    private function imageFields(?string $class = null): array
    {
        $columns = [];
        foreach ($this->registry->all() as $name => $metadata) {
            if ($class !== null && !is_a($class, $metadata->entity, true)) {
                continue;
            }
            foreach ($this->columnsOf($name) as $column) {
                $columns[$metadata->entity . '::' . $column] = [$metadata->entity, $column];
            }
        }

        return $columns;
    }

    private function logFailure(string $value, \Throwable $e): void
    {
        $this->logger->error('Admin: the file "{file}" could not be deleted: {error}', ['file' => $value, 'error' => $e->getMessage(), 'exception' => $e]);
    }
}
