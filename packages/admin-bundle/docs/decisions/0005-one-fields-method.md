---
title: "0005: One fields() method per admin"
summary: Why an admin declares each field once, with where it appears, instead of separate list, form, filter and show methods.
applies_to: 0.1
related: [concepts/design-rules.md]
---

# 0005: One fields() method per admin

- **Status:** accepted, 2026-12-03 (implemented in milestone M1)
- **Context:** in Sonata, an admin repeats the same field names in `configureListFields`, `configureFormFields`, `configureDatagridFilters` and `configureShowFields`, with different options in each.
- **Decision:** an admin class has one `fields(Fields $f)` method. Each field is declared once with its type and options, and says where it appears (`onlyOnIndex()`, `hideOnForm()`, `filterable()`…). Layout (tabs, columns) is declared in the same flow. Optional hooks exist for what is not about fields: `configure()` (sorting, paging, search) and `query()` (scoping).
- **Consequences:** shorter admin classes and one place to read. Pages that need very different fields use explicit visibility per page.
