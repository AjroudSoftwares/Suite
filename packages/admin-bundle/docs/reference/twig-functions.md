---
title: Twig functions
summary: Every Twig function the bundle adds, for the layout (admin_menu, admin_icon…) and the CRUD pages (admin_path, admin_can, admin_value…).
applies_to: 0.1
related: [how-to/override-templates.md, reference/twig-blocks.md, reference/php-api.md]
---

# Twig functions

Available in every template of the app. A test fails if a function exists without a section here. `resource` is an `AdminResource` (or an admin name, where noted), `field` a `Field`, `entity` a record.

## Layout

### admin_settings

`admin_settings(): AdminSettings`. The bundle configuration: `title`, `role`, `locales`, `templatesDir`, `primaryColor`, and the helpers `defaultLocale()`, `isRtl(locale)`, `primaryRgb()`.

### admin_menu

`admin_menu(): list<MenuEntry>`. The sidebar entries for the current user and request: `label`, `translationDomain`, `href` (null for a section), `icon`, `active`, `external`, `children`.

### admin_icon

`admin_icon(name, attributes = {}): string`. Inline SVG for `prefix:name`, from the app's `assets/icons/<prefix>/<name>.svg`, then from the bundle's icons. Default attributes: `class="admin-icon" aria-hidden="true"`; passing `aria-label` makes it an accessible image instead. Renders nothing when the icon does not exist.

```twig
{{ admin_icon('bi:gear', {class: 'admin-icon text-primary'}) }}
```

### admin_template

`admin_template(name, admin = null): string`. The template to use for a bundle template name: the most specific override that exists ([template resolution](../concepts/template-resolution.md)).

```twig
{% extends admin_template('layout.html.twig', resource.name) %}
```

### admin_layout

`admin_layout(admin = null): string`. The layout a page extends: `layout.html.twig`, or `_modal.html.twig` (title and content only) when the page is loaded into a dialog ([decision 0007](../decisions/0007-own-dialogs.md)).

```twig
{% extends admin_layout(resource.name) %}
```

### admin_logout_url

`admin_logout_url(): ?string`. Logout URL of the current firewall, or `null` when the firewall has no logout configured.

### admin_two_factor_url

`admin_two_factor_url(): ?string`. Page where people set up the [second step of their login](../how-to/two-factor-login.md), or `null` when `ajroud_admin.two_factor` is off.

### admin_locale_name

`admin_locale_name(locale): string`. Name of a language in that language (`fr` → "Français").

## CRUD pages

### admin_path

`admin_path(resource, action, entity = null, query = {}): string`. URL of a page of an admin; `resource` may be an admin name. `entity` is required for `detail`, `edit` and `delete`.

```twig
<a href="{{ admin_path('article', 'edit', article) }}">Edit</a>
```

### admin_can

`admin_can(resource, action): bool`. Whether the user may open that page (role and enabled pages). `resource` may be an admin name.

### admin_resource_label

`admin_resource_label(resource, singular = false): string`. The admin's label (or singular), translated.

### admin_resource_for

`admin_resource_for(entity): ?string`. Name of the admin managing a record or class, or `null`.

### admin_field_label

`admin_field_label(resource, field): string`. The field's label: explicit label, else `admin.<admin>.<field>` from `messages` when defined, else the humanized name.

### admin_field_template

`admin_field_template(resource, field): string`. The template displaying that field ([field level of the resolution](../concepts/template-resolution.md)).

### admin_value

`admin_value(entity, field): mixed`. The field's value on a record (getter, isser or public property), `null` when unreadable.

### admin_record

`admin_record(entity): string`. A record as text: `__toString()`, else class name and id.

### admin_id

`admin_id(entity): string`. The record's identifier.

### admin_format_date

`admin_format_date(value, withTime = false): string`. A date in the admin locale (medium format).

### admin_format_number

`admin_format_number(value, decimal = true): string`. A number in the admin locale.

### admin_choice_label

`admin_choice_label(field, value): string`. Label of a choice value: the configured label, the enum's `label()` method, or the humanized enum case.

### admin_relation_options

`admin_relation_options(field): list<object>`. Records offered by a relation filter (200 at most, within the target admin's scope).

### admin_content_locales

`admin_content_locales(): list<string>`. Content languages, the one stored in the entity's columns first (language tabs, detail page).

### admin_upload_url

`admin_upload_url(value): string`. URL of a file stored by an image field (through `FileStorage::url()`).

### admin_money

`admin_money(entity, field, value): string`. A money field's value with its currency (fixed, or read from the record).

### admin_format_percent

`admin_format_percent(value): string`. A fraction as a percentage in the admin locale (0.19 → "19%").

### admin_money_value

`admin_money_value(value, currency): string`. An amount with an ISO currency code ("€1,500.00"), or a plain number without a valid code.

### admin_children

`admin_children(entity, field): array`. What a children field shows: `resource` (the child admin, or null), `mappedBy` (the back-reference property) and `records` (within the child admin's scope).

### admin_actions

`admin_actions(resource, scope): list<ActionMetadata>`. Custom actions of a scope (`row`, `batch`, `page`) the user may run; `batch` also lists the built-in "delete selected" when deleting is allowed.

### admin_action_path

`admin_action_path(resource, action, entity = null, back = null): string`. URL running (or, for confirmed actions, confirming) an action; `back` is the page to return to.

### admin_action_token

`admin_action_token(resource, action): string`. CSRF token value for running an action.

### admin_export_path

`admin_export_path(resource, query = {}): string`. URL of the CSV export of the list, with the given search, filters and sort (`list.query`).

### admin_export_profiles

`admin_export_profiles(resource): list<string>`. Names of the saved export profiles of an admin (the list's Export menu).

### admin_custom_export_path

`admin_custom_export_path(resource, query = {}, profile = null, download = false, format = null): string`. URL of the export page (columns, format, period, profiles) carrying the list's search, filters and sort; with a profile, the page opens with it, with a format (`csv`, `xlsx`, `json`) the page starts in that format, and with `download` the file is downloaded at once (`format: 'xlsx', download: true` gives the list's columns as an Excel file).

### admin_inline_path

`admin_inline_path(resource, entity, field): string`. URL of the one-field form that edits a field from the list (fields with `editableInList()`): GET answers the form as an HTML fragment, POST saves it and answers the cell's new display, or 422 with the form and its errors.

### admin_delete_token

`admin_delete_token(resource, entity): string`. CSRF token value for the delete form of a record.

## Publishing

They answer an empty list when the admin has no workflow ([Publish content](../how-to/publish-content.md)).

### admin_states

`admin_states(resource, entity, texts = false): list`. State of a record in each language, the main one first: `locale`, `place`, `label`, `color` (Bootstrap), `live`, `text` (whether the language has a text) and `returned` (`by` and `at` when a change ended its approval, else `null`). The last two are only looked up with `texts: true`, for one record at a time.

### admin_transitions

`admin_transitions(resource, entity, locale): list`. What the current user can do with a record in a language: `name`, `label`, `style`.

### admin_held_changes

`admin_held_changes(resource, entity = null): list`. The latest 20 changes that wait for someone who may publish, only given to them; of one record, or of the whole admin: `change`, `item`, `fields` (labels), `url` (the form filled with the change, or `null`).

### admin_schedule

`admin_schedule(resource, entity): array|null`. What is planned for a record (`rows`, each with `planned` and `label`), what can be planned (`transitions`) and the server's time `zone`; `null` for those who may not publish, or without `schedulable()`.

### admin_input_labels

`admin_input_labels(resource, inputs): list`. Labels of form inputs: "Title (AR)" for `title__ar`.

### admin_blocks

`admin_blocks(text, record = null): string`. The [content blocks](../how-to/content-blocks.md) of a field as HTML, each with its template. Given the record, their `[^1]` marks link to its sources.

### admin_block_label

`admin_block_label(label): string`. The translated label of a block type or of one of its inputs.

### admin_sources

`admin_sources(record): list`. The [sources](../how-to/cite-sources.md) of a record, by number: `number`, `title`, `author`, `publisher`, `date`, `locator`, `url`; printed, a source is one line. For the pages of your site too. Empty when the module is off.

### admin_cite

`admin_cite(html, record): string`. Cleans a rich text and links its `[^1]` marks to `#source-1`. Needs `ajroud_admin.sources: true`.

### admin_media

`admin_media(file): Media|null`. The image of the [media library](../how-to/media-library.md) with this file, as an image field holds it: `alt(locale)`, `credit`, `licence`, `name`. Null when it is not there or the module is off.

### admin_moderation

`admin_moderation(resource): object|null`. For an admin that extends `ModerationAdmin`: `property`, `statuses` and `counts` by status, for the tabs of its list. Null for the others.

### admin_comments

`admin_comments(resource, entity): object|null`. The [comments of the team](../how-to/comment-on-content.md) for the card of the detail page: `threads` (`comment`, `label`, `answers`) and `fields`. Null when the module is off or the user may not read them.

### admin_source_problems

`admin_source_problems(resource, entity): list`. What is missing before the record can be published: messages in the user's language.

### admin_revision_event

`admin_revision_event(resource, revision): string`. How a version came to be, for the history page: "Changed", "Import", "Publish (AR)".

### admin_revision_fields

`admin_revision_fields(resource, revision): list`. Labels of the fields a version changed.
