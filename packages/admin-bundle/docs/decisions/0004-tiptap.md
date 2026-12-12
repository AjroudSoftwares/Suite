---
title: "0004: Tiptap for rich text"
summary: Why rich-text fields will use Tiptap (MIT) rather than CKEditor 5 (GPL or commercial).
applies_to: 0.1
related: [decisions/0001-own-bundle.md, decisions/0002-no-satellite-bundles.md]
---

# 0004: Tiptap for rich text

- **Status:** accepted, 2026-12-03 (implemented in milestone M2)
- **Context:** CKEditor 4 no longer gets open-source releases. CKEditor 5 is licensed GPL 2+ or commercially, which does not fit an MIT bundle. Tiptap's core and open-source extensions are MIT.
- **Decision:** the rich-text field uses Tiptap through a small script of the bundle; saved HTML is cleaned with `symfony/html-sanitizer`.
- **Consequences:** existing HTML content keeps working. Tiptap's paid "Pro" extensions are not used.
