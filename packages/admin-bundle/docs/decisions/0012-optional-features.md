---
title: "0012: Optional features are modules"
summary: Editing, media, sources, moderation, two-factor login and search are separate switches, each with its own tables and routes, all off by default.
applies_to: 0.7
related: [decisions/0009-what-1-0-promises.md, decisions/0011-publishing-in-the-bundle.md, concepts/design-rules.md]
---

# 0012: Optional features are modules

**Status:** accepted (2026-12-26).

## Context

Version 0.7 adds features that only some apps need. Each stores something, and an app that does not use one must not get its table in the next `doctrine:migrations:diff`.

## Decision

- One switch for each group of features under `ajroud_admin`, off by default. Off means no service, no route and no table.
- An admin then asks for the feature in `configure()`. Asking while the switch is off is an error that names the line to add. The media library and the two-factor login belong to no admin: the switch is enough.
- What stores nothing of the bundle's own needs no switch: content blocks and moderation live in the app's entities.
- The bundle keeps its own tables beside the app's entities (columns `admin` and `record`) instead of asking for new columns or traits. `DeletedRecordListener` empties them when a record is deleted.
- No third-party bundle and no new required package. What needs one (`symfony/http-client`, `symfony/workflow`) is suggested.

## Consequences

- Upgrading changes nothing until a switch is turned on.
- These tables have no foreign key to the app's entities: a record deleted with SQL leaves rows behind, which are ignored.
