---
title: "0009: What 1.0 promises (backward compatibility)"
summary: What Semantic Versioning covers from 1.0 (documented PHP API, attributes, field options, config, routes, Twig blocks and functions, translation keys), what it does not, and how things are deprecated.
applies_to: 0.2
related: [concepts/roadmap.md, reference/php-api.md, concepts/design-rules.md]
---

# 0009: What 1.0 promises (backward compatibility)

- **Status:** accepted, 2026-12-13.
- **Context:** apps and paid modules (Ajroud Suite Enterprise) build on the bundle; they need to know what can change under them. Before 1.0, minor releases (0.2, 0.3…) may break things, with upgrade notes in `CHANGELOG.md`.
- **Decision:** from 1.0, a minor or patch release never breaks what is listed below; only a major release (2.0) may, after a deprecation.

| Covered | Where it is listed |
|---|---|
| Classes and their public methods documented in the PHP API reference (attributes and their parameters, `Admin` and `AdminExtension` methods, `Fields`, field options, `AdminConfig`, `ActionResult`, `MenuItem`, `AdminUrls`, `AdminResponse`, `DashboardInterface`…) | [php-api.md](../reference/php-api.md), [admin-class.md](../reference/admin-class.md), [field-options.md](../reference/field-options.md), [field-types.md](../reference/field-types.md) |
| Configuration keys and their defaults | [configuration.md](../reference/configuration.md) |
| Route names, URL patterns and security attributes | [routes.md](../reference/routes.md), [admin-class.md](../reference/admin-class.md#security-attributes) |
| Twig functions, documented blocks, template names and their resolution order | [twig-functions.md](../reference/twig-functions.md), [twig-blocks.md](../reference/twig-blocks.md), [template-resolution.md](../concepts/template-resolution.md) |
| Translation keys | [translation-keys.md](../reference/translation-keys.md) |
| Theme variables (`--admin-*`) | [customize-theme.md](../how-to/customize-theme.md) |

| Not covered | Why |
|---|---|
| Anything marked `@internal`, and undocumented methods | They are how the bundle works, free to change |
| HTML markup, CSS classes (other than `--admin-*` variables), `data-*` attributes, `admin.js` | Overriding a documented block is the supported way to change a page |
| Vendored front-end libraries (Bootstrap, Tiptap, Chart.js) | Updated in minor releases; their own changes are listed in the CHANGELOG |
| Wording of default labels and messages | Only their keys are stable |

- **Deprecations:** something to remove is deprecated in a minor release (`trigger_deprecation()`, a CHANGELOG "Deprecated" entry with the replacement) and removed in the next major.
- **Supported versions:** PHP 8.5+, Symfony 8.1+ (8.x), Doctrine ORM 3. A minimum version is raised only in a minor release, announced in the CHANGELOG, never in a patch.
- **Consequences:** the documentation rules (rule 3 of AGENTS.md: public or `@internal`) now carry a promise. A breaking change needs a major version, so API reviews happen before 1.0, from real use (0.2.0 added the create/edit-only fields and the save hooks found while building Ajroud Suite modules).
