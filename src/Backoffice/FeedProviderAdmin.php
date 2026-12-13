<?php

declare(strict_types=1);

namespace App\Backoffice;

use AjroudSoftwares\AdminBundle\Action\ActionResult;
use AjroudSoftwares\AdminBundle\Attribute\AsAction;
use AjroudSoftwares\AdminBundle\Attribute\AsAdmin;
use AjroudSoftwares\AdminBundle\Config\ActionScope;
use AjroudSoftwares\AdminBundle\Config\AdminConfig;
use AjroudSoftwares\AdminBundle\Field\Fields;
use AjroudSoftwares\AdminBundle\Resource\Admin;
use App\Entity\FeedProvider;
use App\Service\Feed\FeedAggregator;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * RSS feeds (/admin/feed-provider). Each user sees only their own feeds; RSS readers (ROLE_PODCAST_USER) open them too.
 * Labels: admin.feed_provider.* in translations/messages.*.yml.
 */
#[AsAdmin(FeedProvider::class, label: 'admin.resource.feed_provider', singular: 'admin.resource.feed_provider_one', icon: 'bi:rss', group: 'admin.group.feeds', order: 21, role: 'ROLE_PODCAST_USER')]
final class FeedProviderAdmin extends Admin
{
    public function __construct(
        private readonly Security $security,
        private readonly FeedAggregator $feeds,
    ) {
    }

    public function fields(Fields $fields): void
    {
        $fields->url('link')->filterable();
        $fields->relation('categories')->multiple()->filterable();
        $fields->boolean('important')->filterable()->editableInList();
        $fields->dateTime('createdAt')->hideOnForm();
    }

    public function configure(AdminConfig $config): void
    {
        $config->defaultSort('createdAt', 'DESC');
    }

    public function query(QueryBuilder $query, string $alias): void
    {
        $query->andWhere($alias . '.createdBy = :user')->setParameter('user', $this->security->getUser());
    }

    /** Empties the cache of fetched feeds, so the next visit of "My space" reads them again. */
    #[AsAction(scope: ActionScope::Page, label: 'admin.action.clear_feed_cache', icon: 'bi:arrow-clockwise', role: 'ROLE_ADMIN')]
    public function clearCache(): ActionResult
    {
        return ActionResult::success('admin.action.feed_cache_cleared', ['%count%' => (string) $this->feeds->clearCache()]);
    }
}
