<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Search;

use AjroudSoftwares\AdminBundle\Resource\ResourceRegistry;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Records that changed since the search engine last had their texts.
 *
 * @internal
 */
final class SearchQueue
{
    private bool $isTouched = false;

    public function __construct(private readonly EntityManagerInterface $manager, private readonly ResourceRegistry $registry)
    {
    }

    /** @param class-string $class */
    public function add(string $class, string $id): void
    {
        foreach ($id !== '' ? $this->registry->namesFor($class) : [] as $admin) {
            if ($this->registry->get($admin)->config->getSiteSearch() !== null) {
                $this->manager->getConnection()->insert('admin_search_queue', ['admin' => $admin, 'record' => $id]);
                $this->isTouched = true;
            }
        }
    }

    /** Whether something was added since the last call: then it is worth sending now. */
    public function takeTouched(): bool
    {
        [$touched, $this->isTouched] = [$this->isTouched, false];

        return $touched;
    }

    /** @return array{array<string, list<string>>, int} ids by admin, and up to which row of the queue they go; 0 when it is empty */
    public function next(int $limit): array
    {
        $records = [];
        $last = 0;
        $rows = $this->manager->getConnection()->createQueryBuilder()->select('id', 'admin', 'record')->from('admin_search_queue')->orderBy('id')->setMaxResults($limit)->executeQuery();
        foreach ($rows->iterateNumeric() as [$row, $admin, $id]) {
            if (is_numeric($row) && \is_string($admin) && \is_scalar($id)) {
                $records[$admin][(string) $id] = (string) $id;
                $last = (int) $row;
            }
        }

        return [array_map(array_values(...), $records), $last];
    }

    /** Sent: the rows up to this one, not those added in the meantime. */
    public function done(int $last): void
    {
        $this->manager->getConnection()->executeStatement('DELETE FROM admin_search_queue WHERE id <= ?', [$last]);
    }
}
