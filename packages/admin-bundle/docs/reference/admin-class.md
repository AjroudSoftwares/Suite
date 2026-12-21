---
title: Admin class
summary: The #[AsAdmin] attribute, the Admin base class methods (fields, configure, query, createEntity, save hooks) and AdminConfig settings.
applies_to: 0.1
related: [how-to/create-an-admin.md, reference/field-options.md, reference/field-types.md, reference/php-api.md]
---

# Admin class

## `#[AsAdmin]`

`AjroudSoftwares\AdminBundle\Attribute\AsAdmin`, on a class extending `Admin`. Read when the container is compiled.

| Parameter | Default | Meaning |
|---|---|---|
| `entity` (required) | | The Doctrine entity class |
| `name` | entity short name in kebab case (`feed-category`) | URL segment, route names (`ajroud_admin_feed_category_index`), security attributes (`ADMIN_FEED_CATEGORY_INDEX`), template folder |
| `label` | humanized name | Title of the list page and the menu entry; plain text or a translation key (domain `messages`) |
| `singular` | the label | One record, used in "Add …" |
| `icon` | none | Menu icon, `prefix:name` ([icons](../how-to/add-menu-items.md#icons)) |
| `group` | none | Menu section; admins with the same group share it |
| `role` | `ajroud_admin.role` | Role or security attribute required for every page of this admin |
| `order` | `0` | Menu position, lower first, then by label |
| `menu` | `true` | `false`: no menu entry, for an admin reached from another one (the records of a `children` field, e.g. invoice lines) |

Two admins cannot share a name: set `name` on one of them.

## `Admin` methods

`AjroudSoftwares\AdminBundle\Resource\Admin`. All optional. They run once per request, the first time the admin is used.

| Method | Default | Purpose |
|---|---|---|
| `fields(Fields $fields): void` | `$fields->guess()` | Declare the fields ([options](field-options.md), [types](field-types.md)). `$fields->guess()` adds the guessed ones; `$fields->remove('x')` drops one |
| `configure(AdminConfig $config): void` | nothing | Page settings, below |
| `query(QueryBuilder $query, string $alias): void` | nothing | Restrict the records: applies to the list, the detail, edit and delete pages (out-of-scope records give a 404) and relation filters |
| `createEntity(string $class): object` | `new $class()` | The object behind the create form |
| `beforeSave(object $entity, bool $creating): void` | nothing | The create (`$creating`) or edit form is valid, the record not yet saved: set computed values, stamp, sign. Throwing stops the save |
| `afterSave(object $entity, bool $creating): void` | nothing | The record from the form is saved: send an email, dispatch a message |

The admin is a service: inject what you need in its constructor (for example `Security` to scope by user).

## `AdminConfig`

`AjroudSoftwares\AdminBundle\Config\AdminConfig`, passed to `configure()`.

| Method | Default | Effect |
|---|---|---|
| `defaultSort(string $field, string $direction = 'ASC')` | identifier, descending | Sort when the user has not clicked a header |
| `perPage(int $perPage)` | 25 | Rows per page, 1 to 500 |
| `importable(bool $importable = true)` | off | Adds **Import** to the list: rows of a CSV file become records through the create form ([Import CSV files](../how-to/import-csv.md)). Needs the create page |
| `disable(Action ...$actions)` | all enabled | Removes pages (`Action::New`, `Edit`, `Detail`, `Delete`): their routes answer 403 and their buttons disappear. The list cannot be disabled |

## Security attributes

Each page checks `ADMIN_<NAME>_<ACTION>` (name in upper case, dashes as underscores): granted when the action is enabled and the user has the admin's role, or a role that `ajroud_admin.access` lets in ([Restrict access](../how-to/restrict-access.md)). Custom actions check `ADMIN_<NAME>_RUN`, except the `readOnly` ones. Actions: `INDEX`, `NEW`, `EDIT`, `DETAIL`, `DELETE`, `AUTOCOMPLETE` (the JSON search used by `->autocomplete()` relation fields of other admins; same rule as the list, cannot be disabled).
