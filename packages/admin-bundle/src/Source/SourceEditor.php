<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Source;

use AjroudSoftwares\AdminBundle\Datagrid\ListQuery;
use AjroudSoftwares\AdminBundle\Publishing\ApprovalGuard;
use AjroudSoftwares\AdminBundle\Resource\AdminResource;
use AjroudSoftwares\AdminBundle\Source\Entity\Source;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Adds, saves and deletes the sources of a record.
 *
 * @internal
 */
final readonly class SourceEditor
{
    /** The input LiveGuard is asked about: a source is shown by every language. */
    public const string INPUT = '@sources';

    public function __construct(private EntityManagerInterface $manager, private ListQuery $lists, private ?ApprovalGuard $approvals = null)
    {
    }

    public function find(AdminResource $resource, object $record, int $number): ?Source
    {
        return $this->manager->getRepository(Source::class)->findOneBy(['admin' => $resource->name(), 'record' => $this->lists->identifierValue($resource, $record), 'number' => $number]);
    }

    /** A new one, not saved yet, with the next number. */
    public function next(AdminResource $resource, object $record): Source
    {
        $id = $this->lists->identifierValue($resource, $record);
        $last = $this->manager->createQueryBuilder()->select('MAX(s.number)')->from(Source::class, 's')
            ->where('s.admin = :admin AND s.record = :record')->setParameter('admin', $resource->name())->setParameter('record', $id)
            ->getQuery()->getSingleScalarResult();

        return new Source($resource->name(), $id, (is_numeric($last) ? (int) $last : 0) + 1);
    }

    public function save(AdminResource $resource, object $record, Source $source): void
    {
        $this->change($resource, $record, function () use ($source): void {
            $this->manager->persist($source);
            $this->manager->flush();
        });
    }

    public function delete(AdminResource $resource, object $record, Source $source): void
    {
        $this->change($resource, $record, function () use ($source): void {
            $this->manager->remove($source);
            $this->manager->flush();
        });
    }

    /** @param \Closure(): void $change */
    private function change(AdminResource $resource, object $record, \Closure $change): void
    {
        $this->approvals !== null ? $this->approvals->change($resource, $record, self::INPUT, $change) : $change();
    }
}
