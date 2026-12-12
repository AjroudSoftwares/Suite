---
title: Override templates
summary: Change any part of the admin (layout, one page of one admin, how one field is displayed) by overriding one Twig block or one small template.
applies_to: 0.1
related: [concepts/template-resolution.md, reference/twig-blocks.md, reference/twig-functions.md, reference/translation-keys.md]
---

# Override templates

**Result:** your markup in the admin (a footer, an extra script, a different sidebar), and bundle updates still apply to everything else.

## Steps

1. Find the template and the block: [Twig blocks reference](../reference/twig-blocks.md).
2. Create the same file name under `templates/admin/` (or under the folder set in `ajroud_admin.templates_dir`).
3. Extend the bundle's template with the `@AjroudAdmin/` prefix and override only the block you need.

<!-- example: templates/admin/layout.html.twig -->
```twig
{# templates/admin/layout.html.twig: your layout, built on the bundle's one. Override blocks, never copy the file. #}
{% extends '@AjroudAdmin/layout.html.twig' %}

{% block footer %}
    <footer class="admin-main pt-0 small text-body-secondary">
        © {{ 'now'|date('Y') }} Acme · <a href="https://example.com/help">Help</a>
    </footer>
{% endblock %}
```

Every admin page now uses your layout, because pages extend `admin_template('layout.html.twig')`, which picks your file first.

## One admin, one field

Overrides can target a single admin: put the file in `templates/admin/<admin name>/`. A field's display is its own small template, so changing how one field looks takes a few lines:

<!-- example: templates/admin/article/field/status.html.twig -->
```twig
{# templates/admin/article/field/status.html.twig: how the "status" field of the "article" admin is displayed. #}
{% set colors = {draft: 'secondary', published: 'success', archived: 'dark'} %}
<span class="badge rounded-pill text-bg-{{ colors[value.value] ?? 'light' }}">{{ admin_choice_label(field, value) }}</span>
```

It receives `field`, `value`, `entity`, `resource` and `page` (`index` or `detail`). The full order of lookups is in [template resolution](../concepts/template-resolution.md).

## Recipes

| Goal | Block | Tip |
|---|---|---|
| Add a stylesheet or script | `stylesheets` / `javascripts` | Start with `{{ parent() }}` to keep the bundle's assets |
| Add a favicon or meta tag | `head` | |
| Replace the sidebar or the top bar | `sidebar` / `topbar` | Or override only `_sidebar.html.twig`, `_menu_link.html.twig`, `_topbar.html.twig` |
| Change the list of one admin | `list_table`, `list_row_actions`… in `templates/admin/<admin>/crud/index.html.twig` | Extend `@AjroudAdmin/crud/index.html.twig` |
| Change how a type is displayed everywhere | — | `templates/admin/field/<type>.html.twig` |
| Add buttons under a form | `form_actions` | Start with `{{ parent() }}` |
| Change a message | — | Define the key in `translations/AjroudAdmin.<locale>.yaml` ([keys](../reference/translation-keys.md)) |

## Rules

- Extend `@AjroudAdmin/<name>`, never your own file name: `{% extends 'admin/layout.html.twig' %}` inside `admin/layout.html.twig` loops forever.
- Documented blocks are public API: they keep their names and meaning within a major version. Markup inside them may change.
- Symfony's native override (`templates/bundles/AjroudAdminBundle/…`) also works, but replaces the file for everyone, with no way to call the original. Prefer the folder above.

## Common mistakes

- **Override ignored:** the file is not under `templates/<templates_dir>/` with the exact bundle file name. `templates_dir` defaults to `admin`.
- **Page loses its styles:** a `stylesheets` override without `{{ parent() }}`.
