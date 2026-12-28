---
title: Add actions
summary: Add buttons that run your code on a record, on the selected rows or on the whole list, with confirmation, toasts and CSV export.
applies_to: 0.1
related: [how-to/create-an-admin.md, reference/php-api.md, reference/twig-functions.md, decisions/0007-own-dialogs.md]
---

# Add actions

**Result:** your own buttons on each row and the detail page (row actions), in the bar that appears when rows are selected (batch actions), or next to the list title (page actions). They run a method of your admin and show the result as a toast.

## Steps

Add a public method with `#[AsAction]` to the admin. It receives the record (row), the list of selected records (batch) or nothing (page), and returns an `ActionResult`. Services come from the admin's constructor.

<!-- example: src/Admin/ArticleAdmin.php -->
```php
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
        // Changed from the list without opening the form: a select for the status, a toggle for "featured".
        $fields->choice('status', ArticleStatus::class)->filterable()->editableInList();
        $fields->boolean('featured')->filterable()->editableInList();
        $fields->money('price', currency: 'EUR')->hideOnIndex();
        // Not on the create form: beforeSave() below sets it when the article is published.
        $fields->dateTime('publishedAt')->label('Published on')->filterable()->hideOnCreate();
        $fields->textarea('summary')->help('Shown in lists and search results.');
        // Translatable fields (#[Gedmo\Translatable] on the entity) get language tabs without any option.
        $fields->richText('content');
    }

    public function configure(AdminConfig $config): void
    {
        $config->defaultSort('publishedAt', 'DESC')->perPage(20)->importable();
        // What AI apps may do once connected (MCP module): never publish, and never touch what is online.
        $config->agents()
            ->protect('status', 'publishedAt', 'featured')
            ->publicWhen(static fn (Article $article): bool => $article->getStatus() === ArticleStatus::Published);
    }

    // Runs before the create or edit form saves the article.
    public function beforeSave(object $entity, bool $creating): void
    {
        if ($entity instanceof Article && $entity->getStatus() === ArticleStatus::Published && $entity->getPublishedAt() === null) {
            $entity->setPublishedAt(new \DateTimeImmutable());
        }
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
```

Changes made to the records are saved after the method returns: no need to flush.

## Options

| `#[AsAction(...)]` | Default | Effect |
|---|---|---|
| `scope` | `ActionScope::Row` | `Row`: each row and the detail page. `Batch`: the selected rows. `Page`: next to the list title |
| `label` | humanized method name | Button text, plain text or a translation key |
| `icon` | none | `prefix:name`; row buttons in the list show only the icon |
| `confirm` | `false` | Ask before running (a dialog, or a page without JavaScript). Batch actions always ask, listing the records |
| `role` | none | Role or security attribute needed on top of the admin's role |
| `readOnly` | `false` | The action changes nothing (print, download): people who may only see the records can run it ([Restrict access](restrict-access.md)) |
| `domain` | `'messages'` | Translation domain of the label; `ActionResult::success(…)->withDomain(…)` does the same for the message |
| `style` | `secondary` | Bootstrap color of the button (`primary`, `danger`…) |

| `ActionResult::…` | Result |
|---|---|
| `success('Done: %name%', ['%name%' => …])` | Green toast, back to the page the action started from |
| `error('…')` | Red toast, back to the page |
| `redirect($url, 'optional message')` | Goes to `$url` |
| `response($response)` | Sends any response: a file download, your own page |

## Show details or ask for a value before running

A confirmed action can show more and post extra inputs: override `crud/action.html.twig` in the admin's templates folder, extend the bundle's and fill `confirm_message` and `confirm_fields`. The action reads the inputs from the request (inject `RequestStack` in the admin).

```twig
{# templates/admin/article/crud/action.html.twig #}
{% extends '@AjroudAdmin/crud/action.html.twig' %}

{% block confirm_fields %}
    {% if action.name == 'publish' %}
        <select name="channel" class="form-select w-auto" aria-label="Channel">
            <option value="web">Web</option>
            <option value="newsletter">Newsletter</option>
        </select>
    {% endif %}
{% endblock %}
```

## Built in

- **Delete selected:** a batch action of every admin whose delete page is enabled. Confirmed first; if another record still uses one of them, nothing is deleted.
- **Export CSV:** a button on every list. It downloads the rows the list shows (search, filters and sort applied, every page, 10,000 rows at most) with the list's columns.
- **Dialogs:** delete buttons and confirmed actions open in a dialog over the page; links you add with `data-admin-modal` do too ([decision 0007](../decisions/0007-own-dialogs.md)).

## Rules

- Every action runs as a POST with a CSRF token; records are loaded within the admin's `query()` scope, so an id outside it is refused (row) or skipped (batch).
- The method signature is checked when the container is compiled: one parameter for row and batch actions, none for page actions.
- The URL of an action is `/<admin>/action/<method-in-kebab-case>`; route `ajroud_admin_<admin>_action`.

## Common mistakes

- **"Action … must take the record as its only parameter":** inject services in the constructor, not in the method.
- **Nothing saved:** the method changed a different object than the one it received; work on the record passed in.
