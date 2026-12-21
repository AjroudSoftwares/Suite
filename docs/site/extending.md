---
title: Extending
nav_order: 8
description: Add admin pages, fields, buttons, public site blocks and integrations to Ajroud Suite with modules and extension points, without editing core files.
---

# Extending

Custom work goes in a **module**: a Symfony bundle in `modules/<name>/` (namespace `AjroudSuite\<Name>\`). The core never uses a module class. Modules plug in through the extension points below, so the core can be upgraded without merging your changes.

## Layout

```
modules/<name>/
  src/<Name>Bundle.php      extends App\Module\AbstractModule
  src/Controller/           attribute routes (loaded automatically)
  src/Admin/                #[AsAdmin] pages, #[AsAdminExtension] on core admins
  src/Entity/               Doctrine entities (mapped automatically)
  migrations/               run by app:migrate
  templates/                Twig namespace @<Name>
  translations/             messages.<language>.yml: fr, en, ar, es, de, it, pt, every key in each
  tests/
```

Every class of `src/` is a service (autowired, autoconfigured), except entities and the bundle class.

## Extension points

| To | Use |
|---|---|
| Add an admin page | an `#[AsAdmin]` class (list, forms, filters, actions generated), or a controller with `#[IsGranted('ROLE_ADMIN')]` and a template extending `admin_layout()` |
| Add fields or buttons to a core admin | `#[AsAdminExtension(CoreAdmin::class)]` |
| Make an admin importable from CSV | `$config->importable()` in its `configure()` |
| Add a menu entry or a settings page | listen to `BuildMenuEvent` |
| Add a dashboard widget | implement `Widget` |
| Add markup to the public site | `App\Event\SlotEvent`. Slots: `head`, `nav.links`, `footer.legal`, `home`, `contact.after_form`. Pages are cached for everyone, so nothing in them may depend on the visitor |
| Add a public page | a route with `defaults: ['_public_cache' => true]`, without touching the session or the logged-in user; list it in the sitemap with `App\Event\SitemapEvent` |
| React to a contact or meeting request | `App\Event\ContactReceivedEvent` |
| React to an accepted quote | `App\Event\QuoteAcceptedEvent` |
| Stop a quote, invoice or purchase order from being sent | `App\Event\DocumentSendingEvent::refuse('translation.key')` |
| Add actions to the client's document page | `App\Event\DocumentPageEvent` |
| React to data API writes | `App\Event\ContentWrittenEvent` |
| Add demo data | `App\Event\DemoDataEvent` |
| Provide a core feature | implement `App\Api\ContentApiWrites`, `App\Api\AgentAccess`, `App\Storage\CloudStorage` or `App\Backup\OffsiteBackups` |
| Let a module's records have attachments | nothing to do once they are in the data API (`App\Api\ApiResourceProvider`); a template of your own that replaces `crud/detail.html.twig` includes `backoffice/_attachments.html.twig` |
| Show a hint when a module is installed | `suite_has_module('name')` in Twig |

`tests/Application/ExtensionPointsTest.php` shows each event in use. The full rules are in [modules/README.md](https://github.com/AjroudSoftwares/Suite/blob/main/modules/README.md).

## The admin bundle

The back office is built on our own admin generator, [ajroudsoftwares/admin-bundle](https://github.com/AjroudSoftwares/admin-bundle). It provides:

- list, detail and form pages;
- filters, inline editing in lists, CSV import, actions and dialogs;
- language tabs, rich text, images, dark mode and right-to-left.

Its documentation lives in its repository.

## Rules the tests enforce

- Public pages never touch the session or the logged-in user.
- Every public page has a title, a meta description and one `<h1>`.
- User-facing texts exist in the seven languages (`TranslationsTest`).
- CSS uses logical properties, because the site also renders right-to-left.
- `composer check` must pass. It runs lints, PHPStan and PHPUnit, including the core alone without modules.

Custom development is part of the Enterprise licence (included days each year). [Ask us](https://ajroudsoftwares.tn/en/contact).
