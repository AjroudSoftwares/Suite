<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Publishing;

use AjroudSoftwares\AdminBundle\Publishing\Entity\Revision;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;

/**
 * The admin_revision table. Written without the unit of work, so that adding a revision never saves anything else.
 *
 * @internal
 */
final readonly class RevisionStore
{
    public function __construct(private EntityManagerInterface $manager)
    {
    }

    /** @param list<string> $files */
    public function add(Revision $revision, array $files): void
    {
        $this->manager->getConnection()->insert('admin_revision', [
            'created_at' => $revision->createdAt,
            'admin' => $revision->admin,
            'record' => $revision->record,
            'event' => $revision->event,
            'username' => $revision->username,
            'app' => $revision->app,
            'note' => $revision->note !== null ? mb_substr($revision->note, 0, 255) : null,
            'changed' => $revision->changed,
            'snapshot' => $revision->snapshot,
            'files' => $files !== [] ? '|' . implode('|', $files) . '|' : null,
        ], ['created_at' => Types::DATETIME_IMMUTABLE, 'changed' => Types::JSON, 'snapshot' => Types::JSON]);
    }

    /** @return list<Revision> newest first */
    public function latest(string $admin, string $record, int $limit): array
    {
        return $this->manager->getRepository(Revision::class)->findBy(['admin' => $admin, 'record' => $record], ['id' => 'DESC'], $limit);
    }

    public function find(int $id, string $admin, string $record): ?Revision
    {
        return $this->manager->getRepository(Revision::class)->findOneBy(['id' => $id, 'admin' => $admin, 'record' => $record]);
    }

    /**
     * Keeps the newest revisions of a record.
     *
     * @return list<string> files the deleted ones needed; nothing says they are unused
     */
    public function prune(string $admin, string $record, int $keep): array
    {
        $rows = $this->manager->createQueryBuilder()->select('r.id, r.files')->from(Revision::class, 'r')
            ->where('r.admin = :admin AND r.record = :record')->setParameter('admin', $admin)->setParameter('record', $record)
            ->orderBy('r.id', 'DESC')->setFirstResult($keep)->setMaxResults(1000)->getQuery()->getArrayResult();
        /** @var list<array{id: int, files: ?string}> $rows */
        if ($rows === []) {
            return [];
        }
        $this->manager->getConnection()->executeStatement('DELETE FROM admin_revision WHERE id IN (?)', [array_column($rows, 'id')], [ArrayParameterType::INTEGER]);

        return self::files(array_column($rows, 'files'));
    }

    /**
     * @param list<string> $admins
     *
     * @return list<string>
     */
    public function filesOf(array $admins, string $record): array
    {
        $rows = $this->manager->createQueryBuilder()->select('r.files')->from(Revision::class, 'r')
            ->where('r.admin IN (:admins) AND r.record = :record AND r.files IS NOT NULL')->setParameter('admins', $admins)->setParameter('record', $record)
            ->getQuery()->getSingleColumnResult();

        return self::files(array_values(array_filter($rows, \is_string(...))));
    }

    public function needsFile(string $file): bool
    {
        return $this->manager->createQueryBuilder()->select('r.id')->from(Revision::class, 'r')
            ->where('LOCATE(:file, r.files) > 0')->setParameter('file', '|' . $file . '|')->setMaxResults(1)
            ->getQuery()->getArrayResult() !== [];
    }

    /**
     * @param list<string|null> $lists
     *
     * @return list<string>
     */
    private static function files(array $lists): array
    {
        return array_values(array_unique(array_filter(explode('|', implode('|', $lists)), static fn (string $file): bool => $file !== '')));
    }
}
