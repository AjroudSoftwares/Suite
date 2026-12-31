---
title: "0011: Publishing features in the bundle, off by default"
summary: Why the main language's state stays in the entity, changes to published records wait, the bundle compares saved versions only, and AI apps submit but never publish.
applies_to: 0.6
related: [how-to/publish-content.md, decisions/0010-mcp-server-in-the-bundle.md, concepts/design-rules.md]
---

# 0011: Publishing features in the bundle, off by default

- **Status:** accepted, 2026-12-25.
- **Context:** sites whose content is read by the public need drafts, a review, someone who decides what goes online, the history of a text and a way to show a draft. Each app was writing its own.
- **Decision:**
  1. **The main language's state is in the entity's own column; the other languages are in one table of the bundle.** An app can query, index and export its own column, and an app with one language needs no extra table. No column per language is added to entities.
  2. **Changes that wait are in one table, `admin_change`**, for people and for AI apps (`app` is empty for a person).
  3. **The bundle compares saved versions.** A side-by-side view of a change that is still waiting, with a queue and approve or reject, is left to apps. In the bundle, a person opens the change in the form.
  4. **Where an admin has a workflow, an AI app can submit and never approve or publish**, whatever its level and whoever approved it.
  5. **Symfony Workflow, optional.** It is a Symfony component, so the [dependency policy](0002-no-satellite-bundles.md) allows it; apps that do not publish do not install it.
  6. **Nothing is hidden on the site by magic.** A Doctrine filter would also hide drafts from the admin, from commands and from imports. Pages ask `Publications`.
  7. **An approval is for the text that was read** (added in 0.7.1). A change by someone who may not publish ends it and cancels the planned publication; the change itself is saved, since nothing is online yet. The reason is kept in `admin_schedule`, so the fix needs no migration.
- **Consequences:** forgetting `onlyLive()` in a page shows drafts, which the how-to says first. Deleting a published record stays under the right to delete.
