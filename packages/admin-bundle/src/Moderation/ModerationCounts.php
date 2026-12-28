<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Moderation;

use AjroudSoftwares\AdminBundle\Datagrid\ListQuery;
use AjroudSoftwares\AdminBundle\Resource\AdminResource;

/**
 * How many records of a moderated admin are in each status, for the tabs above its list.
 *
 * @internal
 */
final readonly class ModerationCounts
{
    public function __construct(private ListQuery $lists)
    {
    }

    /** @return array{property: string, counts: array<string, int>, statuses: list<ModerationStatus>}|null null for another admin */
    public function of(AdminResource $resource): ?array
    {
        if (!$resource->admin instanceof ModerationAdmin) {
            return null;
        }
        $property = $resource->admin->statusProperty();
        $counts = [];
        foreach (ModerationStatus::cases() as $status) {
            $counts[$status->value] = $this->lists->countWhere($resource, $property, $status);
        }

        return ['property' => $property, 'counts' => $counts, 'statuses' => ModerationStatus::cases()];
    }
}
