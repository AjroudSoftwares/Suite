---
title: Console commands
summary: admin:make writes an admin class for an entity; admin:debug shows how admins are resolved (fields, pages, routes, templates), as text or JSON.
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
