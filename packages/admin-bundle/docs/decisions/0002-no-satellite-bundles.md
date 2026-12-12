---
title: "0002: No satellite bundles"
summary: Why the menu, dashboard blocks, intl, exporter and translation support are built in instead of coming from KnpMenu and small Sonata bundles.
applies_to: 0.1
related: [concepts/design-rules.md, decisions/0001-own-bundle.md]
---

# 0002: No satellite bundles

- **Status:** accepted, 2026-12-03
- **Context:** Sonata needs KnpMenuBundle, SonataBlockBundle, SonataIntlBundle, SonataExporter, SonataForm/TwigExtensions and SonataTranslationBundle. Each has its own configuration, release cycle and abstractions, for features that take a few hundred lines when written for one purpose.
- **Decision:** dependencies are limited to Symfony components, official Symfony UX packages, Doctrine and Twig extras. The menu is a small set of value objects plus an event; dashboard widgets, CSV export and translatable-field support live in the bundle. Front-end libraries are vendored files served by AssetMapper.
- **Consequences:** fewer moving parts, one configuration file, faster pages. We write and test more code ourselves, kept small by the design rules.
