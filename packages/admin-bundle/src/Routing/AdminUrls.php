<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Routing;

use AjroudSoftwares\AdminBundle\Config\Action;
use AjroudSoftwares\AdminBundle\Datagrid\ListQuery;
use AjroudSoftwares\AdminBundle\Resource\ResourceRegistry;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * URLs of admin pages from PHP (notification links, emails, reports): by admin name, or by the record's class.
 * In Twig, use admin_path().
 */
final readonly class AdminUrls
{
    public function __construct(
        private ResourceRegistry $registry,
        private ListQuery $lists,
        private UrlGeneratorInterface $urls,
    ) {
    }

    /**
     * URL of one page of the admin named $admin; $id is required for detail, edit and delete.
     *
     * @param 'index'|'new'|'detail'|'edit'|'delete' $action
     * @param array<string, mixed>                   $query
     */
    public function generate(string $admin, string $action = 'index', int|string|null $id = null, array $query = [], int $referenceType = UrlGeneratorInterface::ABSOLUTE_PATH): string
    {
        $metadata = $this->registry->get($admin)->metadata;

        return $this->urls->generate($metadata->routeName(Action::from($action)), $query + ($id !== null ? ['id' => $id] : []), $referenceType);
    }

    /**
     * URL of a page of the admin managing $record (an entity, or its class with $id), or null when no admin manages it.
     *
     * @param 'index'|'new'|'detail'|'edit'|'delete' $action
     */
    public function forRecord(object|string $record, string $action = 'edit', int|string|null $id = null, int $referenceType = UrlGeneratorInterface::ABSOLUTE_PATH): ?string
    {
        $metadata = $this->registry->forEntity($record);
        if ($metadata === null) {
            return null;
        }
        if ($id === null && \is_object($record)) {
            $id = $this->lists->identifierValue($this->registry->get($metadata->name), $record);
        }

        return $this->generate($metadata->name, $action, $id, [], $referenceType);
    }
}
