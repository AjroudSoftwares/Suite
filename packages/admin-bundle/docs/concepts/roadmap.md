---
title: Roadmap
summary: Milestones from the layout shell (M0) to 1.0, what each adds, and what is available today.
applies_to: 0.3
related: [concepts/design-rules.md, concepts/architecture.md]
---

# Roadmap

| Milestone | Adds | Status |
|---|---|---|
| **M0 Skeleton** | Layout (sidebar, top bar, dark mode, right-to-left), menu, dashboard shell, theme, docs tooling | ✅ in 0.1-dev |
| **M1 CRUD core** | `#[AsAdmin]` admins with one `fields()` method; list (sort, search, pagination, filters), create/edit forms, detail, delete with confirmation, toasts, access voter, `admin:debug` | ✅ in 0.1-dev |
| **M2a Languages and rich text** | Translatable fields as language tabs (Gedmo adapter), rich text (Tiptap), list field | ✅ in 0.1-dev |
| **M2b Fields** | Relation autocomplete, image upload (`FileStorage`), `admin:make` generator | ✅ in 0.1-dev |
| **0.1.0** | First tagged release, public repository | ✅ 0.1.0 (2026-12-05), 0.1.5 |
| **M3a Actions and dialogs** | `#[AsAction]` row, batch and page actions with confirmation; delete selected; dialogs; CSV export | ✅ in 0.1-dev |
| **M3b Children and money** | Children field (child records from their parent's page, in dialogs, parent preselected, back to the parent), money and percent fields, scripts started inside dialogs | ✅ in 0.1-dev |
| **M4a Dashboard** | `DashboardInterface`: stat cards with trend, Chart.js charts, latest-record tables, links; each widget loaded on its own, optional cache and role | ✅ in 0.1-dev |
| **M4b Pages** | Custom pages with the admin layout (documented, example tested), `topbar_items` block, multiple choices | ✅ in 0.1-dev |
| **M5a Switch** | Pieces for replacing Sonata in a real app: dashboard fallback for users with an admin-specific role, `AdminUrls`, `AdminResponse`, confirmation blocks | ✅ in 0.1-dev |
| **M5b Release** | Docs website (GitHub Pages from `docs/`), Sonata migration guide, public release | ✅ 0.1.0 |
| **0.2.0** | From real use (Ajroud Suite modules): admin extensions, create/edit-only fields (`hideOnCreate()`, `hideOnEdit()`), save hooks (`beforeSave()`, `afterSave()`), translated enum choices; what 1.0 promises ([decision 0009](../decisions/0009-what-1-0-promises.md)) | ✅ 0.2.0 (2026-12-13) |
| **0.3.0** | Import and export: CSV and Excel import through the admin's forms (rules, modes, key fields, documents with lines, exact dry run, profiles, presets, history and undo, background imports through `BackgroundImports`), export profiles (related fields, periods, CSV, Excel, JSON), `ImportRunner` and `ProfileExporter` for code, APIs and AI agents | ✅ 0.3.0 (2026-12-19) |
| **0.7.0** | Access by role (`ajroud_admin.access`), user-defined fields (`Field::path()`), four more interface languages; checked return addresses, files deleted with their records, Arabic search, record and translations saved together. MCP server: AI apps connect with a login, permissions for each admin, drafts and changes held for a person, own tools ([decision 0010](../decisions/0010-mcp-server-in-the-bundle.md)). Publishing: workflow, right to publish, state for each language, history, preview links ([decision 0011](../decisions/0011-publishing-in-the-bundle.md)). Optional features, each with its switch ([decision 0012](../decisions/0012-optional-features.md)): safe editing, scheduled publishing, sources, content blocks, editorial comments, media library, moderation, two-factor login, site search with Meilisearch, MCP resources; checks of accessibility, right-to-left and speed ([Quality checks](quality-checks.md)) | ✅ 0.7.0 (2026-12-28) |
| **0.7.1** | Fix: changing an approved or planned record without the right to publish ends the approval | ✅ 0.7.1 (2026-12-29) |
| **0.8.0** | Imports: the ready-made profile that fits a file is proposed, an empty cell can leave the existing value; `ImportRunner::run()` matches and returns records | ✅ 0.8.0 (2026-12-31) |
| **1.0** | Stable API under [decision 0009](../decisions/0009-what-1-0-promises.md), after a release has run in production with no API change needed | after 0.8 |

## Road to 1.0

1. Close the gaps found in real use, while breaking is still allowed: done in 0.2 (above).
2. Write down what 1.0 promises: [decision 0009](../decisions/0009-what-1-0-promises.md).
3. Release 0.2.0 (public repository, Packagist) and run it in production (ajroudsoftwares.tn and Ajroud Suite installs): done, 0.3.0 and 0.7.0 followed.
4. One more review of the documented API (names, defaults, argument order) with what step 3 teaches; anything renamed goes into the next minor release with upgrade notes.
5. Tag 1.0.0 when a release has run in production for a few weeks without needing an API change.
