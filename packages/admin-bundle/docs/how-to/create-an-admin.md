---
title: Create an admin
summary: Give an entity list, create, edit, detail and delete pages with one class, from zero configuration to custom fields, sorting and scope.
applies_to: 0.1
related: [reference/admin-class.md, reference/field-types.md, reference/field-options.md, how-to/override-templates.md]
---

# Create an admin

**Result:** five pages for an entity (list with search, filters, sorting and pagination; create; edit; detail; delete with confirmation), a menu entry, and access rules.

## 1. The smallest admin

A class that extends `Admin` with the `#[AsAdmin]` attribute. With autoconfiguration (the Symfony default), an empty class is enough: every field is guessed. This one adds a single line, the category's articles, listed on its detail page:

<!-- example: src/Admin/CategoryAdmin.php -->
```php
<?php

declare(strict_types=1);

namespace App\Admin;

use AjroudSoftwares\AdminBundle\Attribute\AsAdmin;
use AjroudSoftwares\AdminBundle\Field\Fields;
use AjroudSoftwares\AdminBundle\Resource\Admin;
use App\Entity\Category;

#[AsAdmin(Category::class, label: 'Categories', singular: 'category', icon: 'bi:tags', group: 'Content')]
final class CategoryAdmin extends Admin
{
    public function fields(Fields $fields): void
    {
        // Every field guessed from the entity, plus its articles, managed from the category's detail page.
        $fields->guess();
        $fields->children('articles');
    }
}
```

The pages live at `/admin/category` (the admin's name is the entity's short name in kebab case). `$fields->guess()` adds the fields of the Doctrine mapping ([guessing rules](../reference/field-types.md#guessing)); it is also what an admin without `fields()` gets.

## 2. Choose the fields

Override `fields()`. Declare each field **once**; it appears on the list, detail and form pages unless you say otherwise. Add `configure()` for sorting and paging, and `query()` to restrict which records the admin can reach.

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

The entity behind it is [docs/examples/src/Entity/Article.php](../examples/src/Entity/Article.php): plain Doctrine attributes and validation constraints, nothing specific to the admin.

## What you get

| Page | Route | Notes |
|---|---|---|
| List | `ajroud_admin_article_index` | Search box over text fields; a filter per `filterable()` field, shown as removable chips; sortable headers; 20 rows per page; cards on phones |
| Create | `ajroud_admin_article_new` | Bootstrap 5 form; validation errors summarized at the top; *Save*, *Save and continue editing*, *Save and add another* |
| Edit | `ajroud_admin_article_edit` | Same form; warns before leaving with unsaved changes |
| Detail | `ajroud_admin_article_detail` | Every field; relations link to their own admin |
| Delete | `ajroud_admin_article_delete` | Confirmation page; deletes on POST with a CSRF token only |

All five check the security attribute `ADMIN_ARTICLE_<PAGE>` (for example `ADMIN_ARTICLE_EDIT`), granted with the admin's role. Use it in your own code too: `is_granted('ADMIN_ARTICLE_NEW')`.

## Recipes

| Need | Do |
|---|---|
| Field only in the list | `->onlyOnIndex()` (also `onlyOnDetail()`, `onlyOnForm()`, `hideOnIndex()`, `hideOnForm()`, `hideOnDetail()`) |
| Read-only field | `->hideOnForm()` |
| Change a value from the list | `->editableInList()`: a click on the cell opens a one-field form (a boolean toggles at once), saved with the edit form's validation, CSRF token and `beforeSave()`/`afterSave()` hooks. Needs edit access |
| Several related records | `$fields->relation('tags')->multiple()` (guessed for many-to-many) |
| Many possible related records | `->autocomplete()`: a search box querying the target's admin instead of a select with every record |
| An image | `$fields->image('cover')` ([upload images](upload-images.md)) |
| An amount | `$fields->money('price', currency: 'EUR')`, or `currencyField: 'currency'` to read the code from the record |
| A rate stored as a fraction | `$fields->percent('vat')` (0.19 is shown and edited as 19 %) |
| Records pointing to this one | `$fields->children('articles')`: a table on the detail page, with add, edit and delete in dialogs; the add form gets the parent preselected |
| Fixed list of values | `$fields->choice('kind', ['a' => 'Kind A', 'b' => 'Kind B'])`, or a backed enum class |
| Label in your language | `->label('Titre')`, or define `admin.<admin name>.<field>` in `translations/messages.<locale>.yaml` |
| Different role for one admin | `#[AsAdmin(..., role: 'ROLE_EDITOR')]`; users with only that role land on it from the dashboard |
| No delete page | `$config->disable(Action::Delete)` in `configure()` |
| Prefill new records | Override `createEntity()` |
| Language tabs | Automatic for `#[Gedmo\Translatable]` properties ([translate fields](translate-fields.md)) |
| Formatted text | `$fields->richText('content')` |
| List of strings (JSON column) | `$fields->list('images')`, one item per line |
| Custom display of one field | A template `templates/admin/<admin name>/field/<field>.html.twig` ([override templates](override-templates.md)) |

Every field method: [field options](../reference/field-options.md). Every type: [field types](../reference/field-types.md).

## Generate the class

`bin/console admin:make Article --group=Content` writes `src/Admin/ArticleAdmin.php` with the guessed fields spelled out ([console commands](../reference/console-commands.md)).

## Check what the bundle resolved

```bash
bin/console admin:debug                 # every admin
bin/console admin:debug article         # fields, pages, routes, security attributes, template candidates
bin/console admin:debug article --format=json
```

## Common mistakes

- **No menu entry, 404 on the pages:** the class is not a service (check your `services.yaml` resource paths) or lacks `#[AsAdmin]`.
- **"Cannot guess a type for …":** the property is not mapped (or is a JSON column); pass a type: `$fields->add('name', FieldType::Text)`.
- **A relation field shows "Category #3":** give the target entity a `__toString()` method.
- **Sorting by a relation does nothing:** relations are not sortable by default; sort by a column instead.
