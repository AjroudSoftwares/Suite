---
title: Roadmap
summary: Milestones from the layout shell (M0) to 1.0 (M5), what each adds, and what is available today.
applies_to: 0.1
related: [concepts/design-rules.md, concepts/architecture.md]
---

# Roadmap

| Milestone | Adds | Status |
|---|---|---|
| **M0 Skeleton** | Layout (sidebar, top bar, dark mode, right-to-left), menu, dashboard shell, theme, docs tooling | ✅ in 0.1-dev |
| **M1 CRUD core** | `#[AsAdmin]` admins with one `fields()` method; list (sort, search, pagination, filters), create/edit forms, detail, delete with confirmation, toasts, access voter, `admin:debug` | ✅ in 0.1-dev |
| **M2a Languages and rich text** | Translatable fields as language tabs (Gedmo adapter), rich text (Tiptap), list field | ✅ in 0.1-dev |
| **M2b Fields** | Relation autocomplete, image upload (`FileStorage`), `admin:make` generator | ✅ in 0.1-dev |
| **0.1.0** | First tagged release, public repository | next |
| **M3a Actions and dialogs** | `#[AsAction]` row, batch and page actions with confirmation; delete selected; dialogs; CSV export | ✅ in 0.1-dev |
| **M3b Children and money** | Children field (child records from their parent's page, in dialogs, parent preselected, back to the parent), money and percent fields, scripts started inside dialogs | ✅ in 0.1-dev |
| **M4a Dashboard** | `DashboardInterface`: stat cards with trend, Chart.js charts, latest-record tables, links; each widget loaded on its own, optional cache and role | ✅ in 0.1-dev |
| **M4b Pages** | Custom pages with the admin layout (documented, example tested), `topbar_items` block, multiple choices | ✅ in 0.1-dev |
| **M5a Switch** | Pieces for replacing Sonata in a real app: dashboard fallback for users with an admin-specific role, `AdminUrls`, `AdminResponse`, confirmation blocks | ✅ in 0.1-dev |
| **M5b Release** | Docs website (GitHub Pages from `docs/`), Sonata migration guide, public release | ✅ 0.1.0 |
| **1.0** | Stable API (Semantic Versioning), after use in production | next |
