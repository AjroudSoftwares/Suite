---
title: "0003: Bootstrap 5.3 as vendored CSS, theme in plain CSS"
summary: Why the bundle ships Bootstrap's compiled CSS (both directions) plus a plain-CSS theme driven by variables, instead of Sass sources.
applies_to: 0.1
related: [how-to/customize-theme.md, concepts/architecture.md]
---

# 0003: Bootstrap 5.3 as vendored CSS, theme in plain CSS

- **Status:** accepted, 2026-12-03
- **Context:** the brief asks for the latest Bootstrap and a modern default look. Bootstrap 6 was in alpha (October 2026), 5.3.9 was the stable release. Right-to-left needs Bootstrap's separate RTL build, which is produced with RTLCSS (Node). Requiring Sass or Node in every host app contradicts "no build step".
- **Decision:** build on Bootstrap 5.3. Vendor its compiled `bootstrap.min.css` and `bootstrap.rtl.min.css` (MIT) in `assets/vendor/bootstrap/`; the layout picks the one matching the language direction. The admin theme is plain CSS: Bootstrap's components are mapped to `--admin-*` variables, and the brand color comes from the configuration. No Bootstrap JavaScript: dropdowns use `<details>`, the rest is a small module.
- **Consequences:** zero front-end tooling for users; theming through CSS variables at runtime. Sass-level customisation (removing components to save bytes) is not offered. Moving to Bootstrap 6 when it is stable means swapping the vendored files and adjusting the variable mapping.
