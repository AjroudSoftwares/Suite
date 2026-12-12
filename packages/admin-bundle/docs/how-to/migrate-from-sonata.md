---
title: Migrate from Sonata Admin
summary: Replace SonataAdminBundle screen by screen - concept map, admin class translation, pages, dashboard blocks, routes, removal steps and deploy pitfalls.
applies_to: 0.1
related: [how-to/create-an-admin.md, how-to/add-actions.md, how-to/add-pages.md, how-to/build-the-dashboard.md, reference/admin-class.md, reference/php-api.md]
---

# Migrate from Sonata Admin

**Result:** your Sonata admins, custom pages and dashboard blocks run on this bundle, old URLs still work, and the Sonata packages are gone. This guide comes from a real migration (14 admins, 6 custom pages).

## Plan

1. Install the bundle **next to Sonata** under another prefix (`/backoffice`), with its own `templates_dir`, so both run at once.
2. Port one admin at a time and compare both screens; your users keep working in Sonata meanwhile.
3. Port the custom pages, dashboard blocks and notification links.
4. Switch the prefix to `/admin`, redirect the old URLs, remove Sonata.

## Concept map

| Sonata | This bundle |
|---|---|
| `AbstractAdmin` + a `sonata.admin` service tag (`model_class`, `label`, `controller`) | A class extending `Admin` with `#[AsAdmin(Entity::class, label: …, icon: …, group: …)]`, autoconfigured ([admin class](../reference/admin-class.md)) |
| `configureFormFields`, `configureListFields`, `configureShowFields`, `configureDatagridFilters` | One `fields(Fields $fields)` method; `onlyOnForm()`, `hideOnIndex()`, `filterable()`… choose the pages ([field options](../reference/field-options.md)) |
| `configureQuery()` / `createQuery()` | `query(QueryBuilder $query, string $alias)`: it also scopes detail, edit, delete and autocomplete |
| `configureRoutes()` removing `create` or `delete` | `configure(AdminConfig $config)` with `$config->disable(Action::New, Action::Delete)` |
| Custom `CRUDController` actions + `configureRoutes()` + `list__action_*.html.twig` | `#[AsAction]` methods returning an `ActionResult` ([add actions](add-actions.md)); confirmation, CSRF and access are handled |
| Batch actions (`configureBatchActions`) | `#[AsAction(scope: ActionScope::Batch)]`; "delete selected" is built in |
| `sonata-project/exporter` | Built-in CSV export of the filtered list |
| `sonata_type_model` / `ModelAutocompleteType` | `relation()`, `->autocomplete()` for large tables |
| `sonata_type_collection` (inline sub-forms) | `children()`: the records are listed on the detail page and edited in dialogs |
| CKEditor (`FOSCKEditorBundle`) | `richText()` (Tiptap, vendored); saved HTML goes through the `ajroud_admin.rich_text` sanitizer |
| `SonataTranslationBundle` (locale switcher, `?tl=`) | Language tabs on every Gedmo translatable field ([translate fields](translate-fields.md)) |
| Dashboard blocks (`sonata.block` services) | Widgets of a `DashboardInterface` service: stat, chart, table, links ([dashboard](build-the-dashboard.md)) |
| `sonata.admin.event.configure.menu.sidebar` / KnpMenu | A `BuildMenuEvent` listener ([menu](add-menu-items.md)) |
| Role handler (`ROLE_APP_ADMIN_POST_EDIT`…) | `ajroud_admin.role`, `#[AsAdmin(role: …)]`, and `ADMIN_<NAME>_<ACTION>` attributes for `is_granted()` |
| `sonata_flash_success` / `sonata_flash_error` | Plain `success` / `error` flashes, shown as toasts |
| `$admin->generateUrl('edit', ['id' => $id])` | `admin_path()` in Twig, `AdminUrls::generate()` / `forRecord()` in PHP |
| `admin_app_post_list` route names | `ajroud_admin_post_index` ([routes](../reference/routes.md)) |

## Port an admin

A typical Sonata admin of four methods:

```php
protected function configureFormFields(FormMapper $form): void
{
    $form->add('title')->add('category', ModelAutocompleteType::class, ['property' => 'name'])->add('price', MoneyType::class);
}
protected function configureListFields(ListMapper $list): void
{
    $list->addIdentifier('title')->add('category')->add('price')->add(ListMapper::NAME_ACTIONS, null, ['actions' => ['edit' => [], 'delete' => []]]);
}
protected function configureDatagridFilters(DatagridMapper $filter): void
{
    $filter->add('category');
}
```

becomes one method:

```php
public function fields(Fields $fields): void
{
    $fields->text('title');
    $fields->relation('category')->autocomplete()->filterable();
    $fields->money('price', 'EUR');
}
```

Start with `$fields->guess()` (or `php bin/console admin:make Post`) and adjust. `php bin/console admin:debug post` prints what the admin ended up with.

## Port the custom pages

- **Templates** extending `@SonataAdmin/standard_layout.html.twig` and filling `sonata_admin_content` extend `admin_layout()` and fill `page_title` and `content` ([add pages](add-pages.md)). Replace Bootstrap 3 classes (`box`, `label label-*`, `btn-default`, `pull-right`) with Bootstrap 5 ones (`card admin-card`, `badge text-bg-*`, `btn-outline-secondary`, logical utilities such as `ms-auto`).
- **Controllers** keep their routes; add `#[IsGranted]` yourself (the bundle protects only its own routes) and a menu entry with `addToSection()`.
- **Pages opened from a list action** (a send form, an import form) become either an `#[AsAction]` with `confirm: true` and the `confirm_fields` block for extra inputs, or a page of yours opened with `data-admin-modal` that answers `AdminResponse::done()`.
- **Buttons next to the list title** (import, export): override `crud/index.html.twig` in the admin's templates folder and fill `page_actions` with `{{ parent() }}`.

## Links stored in your data

Notifications or emails may hold Sonata URLs (`/admin/app/post/12/edit`). Generate new ones with `AdminUrls`, and keep the old ones working with a redirect controller mapping each Sonata code to an admin name:

```php
#[Route('/admin/app/{code}/{rest}', requirements: ['code' => '[a-z]+', 'rest' => '.*'], defaults: ['rest' => ''], methods: ['GET'])]
public function legacy(string $code, string $rest, AdminUrls $urls): RedirectResponse
{
    $admin = self::ADMINS[$code] ?? null; // ['post' => 'post', 'blogcategory' => 'blog-category', …]
    if ($admin === null) {
        return $this->redirectToRoute(AdminRouteLoader::DASHBOARD);
    }
    $url = match (true) {
        (bool) preg_match('#^([^/]+)/(edit|show)$#', $rest, $m) => $urls->generate($admin, $m[2] === 'show' ? 'detail' : 'edit', $m[1]),
        $rest === 'create' => $urls->generate($admin, 'new'),
        default => $urls->generate($admin),
    };

    return $this->redirect($url, Response::HTTP_MOVED_PERMANENTLY);
}
```

Add `/admin/dashboard` → the dashboard as well.

## Remove Sonata

1. Routes: change the bundle's prefix to `/admin`; delete `config/routes/sonata_admin.yaml` and the `sonata_translation` import.
2. Config: delete `config/packages/sonata_*.yaml` and `fos_ckeditor.yaml`; remove the bundles from `config/bundles.php` (Sonata, `KnpMenuBundle`, `FOSCKEditorBundle`, and `StimulusBundle` if only Sonata pulled it in).
3. Code: delete the `AbstractAdmin` classes, their `sonata.admin` services, the `CRUDController` subclasses, block services and Sonata templates.
4. Packages: remove `sonata-project/*` and `friendsofsymfony/ckeditor-bundle` from `composer.json`, drop the `ckeditor:install` auto-script, then `composer update "sonata-project/*" "knplabs/*" friendsofsymfony/ckeditor-bundle --with-dependencies`. Check what else leaves with them (`twig/string-extra`, `symfony/stimulus-bundle`): require it explicitly if you use it.
5. Forms outside the admin that used `CKEditorType` (a public contact form) need another type: a `TextareaType`, or the bundle's rich-text widget inside the admin.
6. `grep -ri "sonata\|knp_menu\|ckeditor" src templates config` must come back empty.

## Pitfalls

- **Deploys that never delete files** (zip or rsync without `--delete`): a leftover `config/packages/sonata_admin.yaml` configures a bundle that no longer exists and the container fails to compile. Delete removed config and classes on the server as part of the release.
- **Users with narrower roles** (Sonata role handler): give their admins `#[AsAdmin(role: …)]`. Users without `ajroud_admin.role` are sent from the dashboard to the first admin they may open.
- **Entity inheritance**: an admin of the exact class wins over one of a parent class (`Meeting extends Contact`), so links and `forRecord()` reach the right admin; still scope the parent admin's `query()` (`NOT INSTANCE OF`) if its list must exclude children.
- **Rich text**: Tiptap keeps paragraphs, headings, lists, links, bold, italic, underline, quotes and code. CKEditor-only markup (tables, colors, fonts) is dropped when a record is saved again.
