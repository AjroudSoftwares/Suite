<?php

declare(strict_types=1);

namespace App\Backoffice;

use AjroudSoftwares\AdminBundle\Attribute\AsAdmin;
use AjroudSoftwares\AdminBundle\Config\AdminConfig;
use AjroudSoftwares\AdminBundle\Field\Fields;
use AjroudSoftwares\AdminBundle\Resource\Admin;
use App\Entity\FeedCategory;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * RSS feed categories (/admin/feed-category). Each user sees only their own; RSS readers (ROLE_PODCAST_USER) open them too.
 * Labels: admin.feed_category.* in translations/messages.*.yml.
 */
#[AsAdmin(FeedCategory::class, label: 'admin.resource.feed_category', singular: 'admin.resource.feed_category_one', icon: 'bi:tags', group: 'admin.group.feeds', order: 20, role: 'ROLE_PODCAST_USER')]
final class FeedCategoryAdmin extends Admin
{
    public function __construct(private readonly Security $security)
    {
    }

    public function fields(Fields $fields): void
    {
        $fields->text('title')->filterable();
        $fields->text('description');
        $fields->relation('createdBy')->hideOnForm();
        $fields->dateTime('createdAt')->hideOnForm();
        $fields->dateTime('updatedAt')->hideOnForm()->hideOnIndex();
    }

    public function configure(AdminConfig $config): void
    {
        $config->defaultSort('title');
    }

    public function query(QueryBuilder $query, string $alias): void
    {
        $query->andWhere($alias . '.createdBy = :user')->setParameter('user', $this->security->getUser());
    }
}
