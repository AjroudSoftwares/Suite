---
title: Design rules
summary: The rules every change to the bundle follows (small classes, config as data, one template per page, dependency policy, docs with code).
applies_to: 0.1
related: [concepts/architecture.md, decisions/0001-own-bundle.md, decisions/0002-no-satellite-bundles.md, decisions/0006-docs-for-people-and-agents.md]
---

# Design rules

These rules settle design questions. A change that breaks one needs a new decision record in `docs/decisions/`.

| Rule | In practice |
|---|---|
| **Small classes, one job each** | Classes that describe (configuration, admin definitions) never do work; services that do work (routing, querying, rendering) never hold configuration. No class above ~300 lines. |
| **Configuration is data** | Attributes are read when the container is compiled; per request, `fields()` and `configure()` run once (plain method calls) and their result is locked. No reflection or config merging at runtime. |
| **Declare a field once** | One `fields()` method; each field says where it appears (list, form, detail, filter). |
| **One template per page** | Pages are small and overridable per admin; the same template renders in a dialog (`admin_layout()`), no separate ajax templates. |
| **Explicit over magic** | Guessed defaults are fine when one line overrides them and a debug command shows the result. |
| **Dependency policy** | PHP: Symfony components, official Symfony UX packages, Doctrine, Twig extras. No third-party bundles. JS and CSS: vendored files served by AssetMapper; no Node build in the host app. |
| **Small, marked public API** | Documented in the reference; everything else `@internal`. Semantic versioning from 1.0. |
| **Docs ship with the code** | A feature is done when its reference entry, a recipe and a tested example are in the same commit. |
| **Tested and typed** | PHPStan level max; every behaviour covered by a test; examples run in the test app. |
| **Accessible and bidirectional** | Logical CSS properties only; one `<h1>` per page; keyboard reachable; labels on icon buttons. |
