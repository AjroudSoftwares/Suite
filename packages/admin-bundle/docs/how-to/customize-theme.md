---
title: Customize the theme
summary: Set the brand color in config, then adjust spacing, fonts and dark-mode colors with --admin-* CSS variables, without a build.
applies_to: 0.1
related: [reference/configuration.md, how-to/override-templates.md, decisions/0003-bootstrap-plain-css.md]
---

# Customize the theme

**Result:** the admin in your colors, in light and dark mode, without compiling Sass.

## 1. Brand color

Set `ajroud_admin.theme.primary` (a `#rrggbb` color). It drives buttons, links, focus rings, checkboxes, pagination and the active menu entry; dark mode derives a lighter shade for text automatically.

```yaml
ajroud_admin:
    theme:
        primary: '#3b7540'
```

## 2. Everything else: CSS variables

Write a stylesheet that sets `--admin-*` variables:

<!-- example: assets/styles/admin-theme.css -->
```css
/* assets/styles/admin-theme.css: brand tweaks on top of the bundle theme (load it from the stylesheets block). */
:root {
    --admin-sidebar-width: 17rem;
    --admin-radius: .5rem;
    --admin-font: "Inter", system-ui, sans-serif;
}

[data-bs-theme="dark"] {
    --admin-body-bg: #0b1220;
    --admin-surface: #111a2e;
}
```

Load it after the bundle's CSS, from the `stylesheets` block of your layout ([override templates](override-templates.md)):

```twig
{% block stylesheets %}
    {{ parent() }}
    <link rel="stylesheet" href="{{ asset('styles/admin-theme.css') }}">
{% endblock %}
```

## Variables

| Variable | Default (light / dark) | Used for |
|---|---|---|
| `--admin-font` | system font stack | All text |
| `--admin-sidebar-width` | `16rem` | Sidebar, expanded |
| `--admin-sidebar-collapsed-width` | `4.5rem` | Sidebar, icons only |
| `--admin-topbar-height` | `3.75rem` | Top bar and brand row |
| `--admin-radius` | `.75rem` | Cards, alerts |
| `--admin-body-bg` | `#f5f7fa` / `#0f1216` | Page background |
| `--admin-surface` | `#fff` / `#171b21` | Cards, dropdowns |
| `--admin-sidebar-bg` | `#fff` / `#13171c` | Sidebar |
| `--admin-border` | `#e4e7ec` / `#262c35` | Borders, dividers |
| `--admin-muted` | `#667085` / `#98a2b3` | Secondary text, section titles |
| `--admin-secondary-text` | `#565e66` / `#a7afbc` | Text of secondary buttons and neutral badges |
| `--admin-success-text`, `--admin-danger-text` | `#146c43` / `#75b798`, `#b02a37` / `#ea868f` | Good and bad news on the page background, delete buttons |
| `--admin-primary-text` | primary / lighter primary | Links and active text |

Bootstrap's own variables (`--bs-*`) and utility classes work as usual.

## Rules

- Do not set `--admin-primary` in CSS: the layout sets it from the config, together with the RGB value Bootstrap needs.
- Write new rules with logical properties (`margin-inline-start`, not `margin-left`) so they also work right-to-left.
