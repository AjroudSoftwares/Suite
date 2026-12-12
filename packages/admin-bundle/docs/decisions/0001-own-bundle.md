---
title: "0001: Our own bundle, MIT, not a Sonata fork"
summary: Why the bundle is written from scratch with a Sonata-like model, published as ajroudsoftwares/admin-bundle under MIT.
applies_to: 0.1
related: [concepts/design-rules.md, decisions/0002-no-satellite-bundles.md]
---

# 0001: Our own bundle, MIT, not a Sonata fork

- **Status:** accepted, 2026-12-03
- **Context:** the AjroudSoftwares app ran Sonata Admin 4 (AdminLTE 2, Bootstrap 3, jQuery). It was hard to theme, configured through long `configure*` methods, depended on bundles without stable releases (translation bundle) or out of support (CKEditor 4), and centred on an `AbstractAdmin` class of about 3,000 lines. A fork would inherit all of that.
- **Decision:** write a new bundle from scratch. Keep the concepts users know (admin = resource; list, form, detail, filters; dashboard groups), drop the legacy. Package `ajroudsoftwares/admin-bundle`, namespace `AjroudSoftwares\AdminBundle`, MIT license, public repository in the company's GitHub organisation.
- **Consequences:** we maintain it ourselves. Migrating from Sonata is mechanical but manual; the app moves one screen at a time, with both admins running side by side. MIT keeps the bundle usable in any project, which rules out GPL-only dependencies (see 0004).
