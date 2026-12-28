---
title: Console commands
summary: admin:make writes an admin class; admin:debug shows how admins are resolved, as text or JSON; admin:publishing:init and admin:publishing:run serve the workflow.
applies_to: 0.1
related: [how-to/create-an-admin.md, concepts/template-resolution.md]
---

# Console commands

## `admin:make`

```bash
bin/console admin:make <Entity> [--namespace=App\Admin] [--group=Content] [--icon=bi:newspaper] [--dry-run]
```

Writes `src/Admin/<Entity>Admin.php` with `#[AsAdmin]` and one `fields()` line per guessed field (the same fields an empty admin gets, written out so you can edit them). `<Entity>` is a class name or a short name in `App\Entity`. `--dry-run` prints the class instead of writing it. An existing file is never overwritten.

## `admin:debug`

```bash
bin/console admin:debug [<admin>] [--format=txt|json]
```

| Call | Shows |
|---|---|
| `admin:debug` | Every admin: name, entity, label, group, role |
| `admin:debug article` | One admin: settings, each field (type, pages, sortable, searchable, template candidates), each page (enabled, route, security attribute), page template candidates |
| `--format=json` | The same data as JSON |

The JSON output is meant for scripts and AI agents: it is what the bundle actually does, so prefer it to reading the admin class and guessing. Keys: `admin`, `fields[]` (`name`, `type`, `pages`, `sortable`, `searchable`, `translatable`, `template`), `actions[]` (`action`, `enabled`, `route`, `attribute`), `templates[]` (`page`, `candidates`). Template candidates are listed in order; the first existing one is used.

## `admin:media:index`

```bash
bin/console admin:media:index
```

Only with the media module. Puts the images that records already use into the library. It can run again ([Media library](../how-to/media-library.md)).

## `admin:publishing:init`

```bash
bin/console admin:publishing:init <admin>
```

Only with the publishing module. Once, after turning on `perLanguage()` for content that already exists: each translation gets the state of its record. Languages that already have a state are left alone, so it can run again ([Publish content](../how-to/publish-content.md)).

## `admin:publishing:run`

```bash
bin/console admin:publishing:run
```

Only with the publishing module. Makes the planned publications whose time has come and prints how many. Run it every few minutes, for example with cron ([Schedule publishing](../how-to/schedule-publishing.md)).

## `admin:search:index`

```bash
bin/console admin:search:index [admin]
```

Only with the site search. Empties the search engine and fills it again, for one admin or for all: once after turning it on, then after a change of `siteSearch()` ([Search your site](../how-to/search-your-site.md)).

## `admin:search:sync`

```bash
bin/console admin:search:sync
```

Only with the site search. Sends the changes that could not be sent when they were made. Run it every few minutes.

## `admin:two-factor:reset`

```bash
bin/console admin:two-factor:reset <user>
```

Only with the two-factor login. For someone who lost both the phone and the recovery codes: they log in with the password alone and can set it up again ([Two-factor login](../how-to/two-factor-login.md)).
