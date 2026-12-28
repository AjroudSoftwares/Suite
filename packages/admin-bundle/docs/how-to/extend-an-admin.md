---
title: Extend an admin
summary: Add fields, settings and action buttons to an admin you don't own (another bundle's, or the app's from an optional bundle) with #[AsAdminExtension].
applies_to: 0.1
related: [how-to/add-actions.md, how-to/create-an-admin.md, reference/php-api.md]
---

# Extend an admin

**Result:** an admin gets extra fields, settings or buttons from a class that lives elsewhere: an optional bundle (a paid module, a plugin) adds its features to the app's admins, and removing the bundle removes them, without an `if` in the admin.

## Steps

Create a class extending `AdminExtension` with `#[AsAdminExtension(TheAdmin::class)]`. With the default `services.yaml` (autoconfiguration) there is nothing to register; in a bundle, declare the class as a service with `autoconfigure: true`.

<!-- example: src/Admin/CategoryPublishingExtension.php -->
```php
<?php

declare(strict_types=1);

namespace App\Admin;

use AjroudSoftwares\AdminBundle\Action\ActionResult;
use AjroudSoftwares\AdminBundle\Attribute\AsAction;
use AjroudSoftwares\AdminBundle\Attribute\AsAdminExtension;
use AjroudSoftwares\AdminBundle\Field\Fields;
use AjroudSoftwares\AdminBundle\Resource\AdminExtension;
use App\Entity\ArticleStatus;
use App\Entity\Category;

/**
 * Adds a field and a button to CategoryAdmin without touching it, as an optional bundle would.
 * Services come from the extension's constructor, like in an admin.
 */
#[AsAdminExtension(CategoryAdmin::class)]
final class CategoryPublishingExtension extends AdminExtension
{
    public function fields(Fields $fields): void
    {
        // Runs after CategoryAdmin::fields(): the guessed name gets a help text.
        $fields->get('name')?->help('Shown in the article list.');
    }

    #[AsAction(icon: 'bi:send-check', confirm: true)]
    public function publishDrafts(Category $category): ActionResult
    {
        $count = 0;
        foreach ($category->getArticles() as $article) {
            if ($article->getStatus() === ArticleStatus::Draft) {
                $article->setStatus(ArticleStatus::Published);
                ++$count;
            }
        }

        return ActionResult::success(\sprintf('%d drafts published in "%s".', $count, $category->getName()));
    }
}
```

- `fields(Fields $fields)` runs after the admin's `fields()`: add fields, change one with `$fields->get('name')`, or `remove()` one.
- `configure(AdminConfig $config)` runs after the admin's `configure()`.
- `beforeSave()` and `afterSave()` run after the admin's own (same arguments: the record, and whether it is being created), and at the same moment: `beforeSave()` inside the transaction that saves the record, `afterSave()` once it is committed.
- Public methods with `#[AsAction]` become actions of the admin, exactly as if the admin declared them (same scopes, confirmation, roles, URL `/<admin>/action/<method-in-kebab-case>`); they run on the extension, so its constructor gets the services.
- Several extensions of one admin run from the highest `priority` to the lowest (default 0).

## Fields stored in a JSON column

A field does not need a column of its own: `path()` reads and writes it at a property path, such as a key of an array property mapped to a JSON column. This is how an app adds fields its users define (a definitions table read in `fields()`, which runs on each request):

```php
public function fields(Fields $fields): void
{
    foreach ($this->definitions->of('client') as $definition) {
        $fields->add('custom_' . $definition->getName(), FieldType::Text)
            ->path('extra[' . $definition->getName() . ']') // getExtra(): array, setExtra(array)
            ->label($definition->getLabel());
    }
}
```

The value is then in the create and edit forms, the list and detail pages, CSV import and export. Such a field is never sortable, searchable or filterable, nor editable in the list (there is no column to query), and cannot be an import key. Dates are kept as `YYYY-MM-DD` strings.

## Checks

Errors are reported when the container is compiled, not at runtime:

- the target class is not an admin (no `#[AsAdmin]` service);
- the class does not extend `AdminExtension`;
- an extension action has the same name as another action of the admin.

`bin/console admin:debug <admin>` shows the extensions of an admin, in the order they run.
