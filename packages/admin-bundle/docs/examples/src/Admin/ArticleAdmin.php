<?php

declare(strict_types=1);

namespace App\Admin;

use AjroudSoftwares\AdminBundle\Action\ActionResult;
use AjroudSoftwares\AdminBundle\Attribute\AsAction;
use AjroudSoftwares\AdminBundle\Attribute\AsAdmin;
use AjroudSoftwares\AdminBundle\Config\ActionScope;
use AjroudSoftwares\AdminBundle\Config\AdminConfig;
use AjroudSoftwares\AdminBundle\Field\Fields;
use AjroudSoftwares\AdminBundle\Resource\Admin;
use App\Entity\Article;
use App\Entity\ArticleStatus;
use Doctrine\ORM\QueryBuilder;

#[AsAdmin(Article::class, label: 'Articles', singular: 'article', icon: 'bi:newspaper', group: 'Content')]
final class ArticleAdmin extends Admin
{
    public function fields(Fields $fields): void
    {
        $fields->id();
        $fields->text('title')->filterable();
        $fields->relation('category')->filterable()->autocomplete();
        $fields->image('cover');
        $fields->choice('status', ArticleStatus::class)->filterable();
        $fields->boolean('featured')->filterable();
        $fields->money('price', currency: 'EUR')->hideOnIndex();
        $fields->dateTime('publishedAt')->label('Published on')->filterable();
        $fields->textarea('summary')->help('Shown in lists and search results.');
        // Translatable fields (#[Gedmo\Translatable] on the entity) get language tabs without any option.
        $fields->richText('content');
    }

    public function configure(AdminConfig $config): void
    {
        $config->defaultSort('publishedAt', 'DESC')->perPage(20);
    }

    // A button on each row and on the detail page.
    #[AsAction(icon: 'bi:send', style: 'primary')]
    public function publish(Article $article): ActionResult
    {
        if ($article->getStatus() === ArticleStatus::Published) {
            return ActionResult::error('"%title%" is already published.', ['%title%' => (string) $article]);
        }
        $article->setStatus(ArticleStatus::Published)->setPublishedAt(new \DateTimeImmutable());

        return ActionResult::success('"%title%" is published.', ['%title%' => (string) $article]);
    }

    /**
     * On the selected rows (always confirmed first).
     *
     * @param list<Article> $articles
     */
    #[AsAction(scope: ActionScope::Batch, label: 'Archive', icon: 'bi:archive', style: 'danger')]
    public function archive(array $articles): ActionResult
    {
        foreach ($articles as $article) {
            $article->setStatus(ArticleStatus::Archived);
        }

        return ActionResult::success('%count% articles archived.', ['%count%' => (string) \count($articles)]);
    }

    // Archived articles are kept in the database but never listed, shown or edited here.
    public function query(QueryBuilder $query, string $alias): void
    {
        $query->andWhere($alias . '.status != :archived')->setParameter('archived', ArticleStatus::Archived);
    }
}
