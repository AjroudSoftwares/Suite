---
title: "0007: Own dialogs instead of Turbo Frames"
summary: Why pages open in dialogs with a small built-in script and a bare layout, instead of depending on Turbo.
applies_to: 0.1
related: [how-to/add-actions.md, concepts/design-rules.md]
---

# 0007: Own dialogs instead of Turbo Frames

- **Status:** accepted, 2026-12-05
- **Context:** the plan said pages would open in modals through Turbo Frames. Turbo brings a navigation model (Drive, frames, streams) the admin does not otherwise need, about 30 KB of JavaScript, and rules of its own (redirect handling, frame ids) that every page template would have to follow.
- **Decision:** a link with `data-admin-modal` makes admin.js fetch its page with the header `X-Admin-Modal`. Pages extend `admin_layout()`, which then returns `_modal.html.twig` (title and content, no sidebar), so **the same template** serves the full page and the dialog. Forms in the dialog are submitted by fetch; a successful save, delete or action answers `204` with the next URL in `X-Admin-Modal-Done`, and the page goes there. Without JavaScript, the links open the full page.
- **Consequences:** about 80 lines of JavaScript, no dependency, no new rules for templates. Scripts of a page (rich text, autocomplete) are not started inside a dialog yet: dialogs are used for confirmations and short forms.
