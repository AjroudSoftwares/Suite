<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Tests\App;

use App\Entity\Article;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Query\Filter\SQLFilter;

/** Hides some rows from every query, as a soft-delete filter does. */
final class HideDraftsFilter extends SQLFilter
{
    public function addFilterConstraint(ClassMetadata $targetEntity, string $targetTableAlias): string
    {
        return $targetEntity->getName() === Article::class ? $targetTableAlias . ".status <> 'draft'" : '';
    }
}
