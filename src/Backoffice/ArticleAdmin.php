<?php

declare(strict_types=1);

namespace App\Backoffice;

use AjroudSoftwares\AdminBundle\Attribute\AsAdmin;
use AjroudSoftwares\AdminBundle\Config\AdminConfig;
use AjroudSoftwares\AdminBundle\Field\Fields;
use AjroudSoftwares\AdminBundle\Resource\Admin;
use App\Entity\Article;

/**
 * Insights articles. Title, summary and content are translated (language tabs): without a title in a language,
 * the article is not shown in that language.
 */
#[AsAdmin(Article::class, label: 'admin.resource.article', singular: 'admin.resource.article_one', icon: 'bi:journal-text', group: 'admin.group.content', order: 2)]
final class ArticleAdmin extends Admin
{
    public function fields(Fields $fields): void
    {
        $fields->id();
        $fields->text('title')->filterable()->help('admin.article.title_help');
        $fields->textarea('summary')->help('admin.article.summary_help');
        $fields->richText('content');
        $fields->dateTime('publishedAt')->filterable()->help('admin.article.published_help');
    }

    public function configure(AdminConfig $config): void
    {
        $config->defaultSort('publishedAt', 'DESC');
    }
}
