<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Publishing;

use AjroudSoftwares\AdminBundle\Datagrid\ListQuery;
use AjroudSoftwares\AdminBundle\Publishing\Entity\PlannedTransition;
use AjroudSoftwares\AdminBundle\Resource\AdminResource;
use AjroudSoftwares\AdminBundle\Resource\ResourceRegistry;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Why an approval or a plan no longer holds, kept in the admin_schedule table for the person who decides again. Seen
 * by every admin of the same entity.
 *
 * @internal
 */
final readonly class ReviewNotes
{
    public function __construct(private EntityManagerInterface $manager, private ResourceRegistry $registry, private ListQuery $lists)
    {
    }

    /**
     * @param list<string> $transitions
     *
     * @return list<string> languages in which one of these transitions is planned
     */
    public function planned(AdminResource $resource, object $record, array $transitions): array
    {
        $rows = $this->manager->createQueryBuilder()->select('DISTINCT p.locale')->from(PlannedTransition::class, 'p')
            ->where('p.admin IN (:admins) AND p.record = :record AND p.state = :waiting AND p.transition IN (:transitions)')
            ->setParameter('admins', $this->admins($resource))->setParameter('record', $this->lists->identifierValue($resource, $record))
            ->setParameter('waiting', PlannedTransition::WAITING)->setParameter('transitions', $transitions)
            ->getQuery()->getSingleColumnResult();

        return array_values(array_filter($rows, \is_string(...)));
    }

    /** @param list<string> $transitions */
    public function cancel(AdminResource $resource, object $record, string $locale, array $transitions, string $who): void
    {
        $this->manager->getConnection()->executeStatement(
            'UPDATE admin_schedule SET state = ?, error = ? WHERE admin IN (?) AND record = ? AND locale = ? AND state = ? AND transition IN (?)',
            [PlannedTransition::CANCELLED, $who, $this->admins($resource), $this->lists->identifierValue($resource, $record), $locale, PlannedTransition::WAITING, $transitions],
            [2 => ArrayParameterType::STRING, 6 => ArrayParameterType::STRING],
        );
    }

    /** Notes who changed a record after its approval. */
    public function add(AdminResource $resource, object $record, string $locale, string $username, ?string $app): void
    {
        $this->manager->getConnection()->insert('admin_schedule', [
            'admin' => $resource->name(), 'record' => $this->lists->identifierValue($resource, $record), 'locale' => $locale, 'transition' => '',
            'due_at' => new \DateTimeImmutable(), 'username' => $username, 'state' => PlannedTransition::RETURNED, 'error' => $app,
        ], ['due_at' => Types::DATETIME_IMMUTABLE]);
    }

    /** Somebody decided: the note has done its work, and once the record is public so have the cancelled plans. */
    public function settle(AdminResource $resource, object $record, string $locale, bool $public): void
    {
        $this->manager->getConnection()->executeStatement(
            'DELETE FROM admin_schedule WHERE admin IN (?) AND record = ? AND locale = ? AND state IN (?)',
            [$this->admins($resource), $this->lists->identifierValue($resource, $record), $locale, $public ? [PlannedTransition::RETURNED, PlannedTransition::CANCELLED] : [PlannedTransition::RETURNED]],
            [0 => ArrayParameterType::STRING, 3 => ArrayParameterType::STRING],
        );
    }

    /** @return array<string, PlannedTransition> by language, the latest */
    public function of(AdminResource $resource, object $record): array
    {
        $rows = $this->manager->getRepository(PlannedTransition::class)->findBy(
            ['admin' => $this->admins($resource), 'record' => $this->lists->identifierValue($resource, $record), 'state' => PlannedTransition::RETURNED],
            ['id' => 'ASC'],
        );

        return array_combine(array_column($rows, 'locale'), $rows);
    }

    /** @return list<string> */
    private function admins(AdminResource $resource): array
    {
        return $this->registry->namesFor($resource->metadata->entity);
    }
}
