# AjroudSoftwares Admin Bundle

A modern admin generator for Symfony 8, built to be easy to read, theme and extend.

- **Modern by default:** Bootstrap 5.3, dark mode, right-to-left layouts, keyboard and screen-reader friendly.
- **No satellite bundles:** menu, dashboard and translations are built in. No Node, no Sass, no importmap entries: assets are served by AssetMapper.
- **Templates you can change:** override one Twig block in one file of your app; the rest keeps getting updates.
- **Multilingual:** interface in English, French, Arabic, Spanish, German, Italian and Portuguese; translatable fields as language tabs.
- **Documented for people and AI agents:** every example is a tested file; `llms.txt` indexes every page.

> **Status: 0.8, used in production** by [Ajroud Suite](https://docs.ajroudsoftwares.tn). Before 1.0, a minor release may change the API; the [changelog](CHANGELOG.md) says how to upgrade.

## What you get

One class per entity, with one `fields()` method, gives you:

- a list with search, filters, sorting and inline editing; create, edit, detail and delete pages;
- fields for text, rich text (Tiptap), dates, money, choices, relations with autocomplete, images, lists and child records;
- your own buttons on a row, a selection or the page (`#[AsAction]`), in dialogs;
- import and export in CSV and Excel, with saved profiles, an exact check before importing, and undo;
- a dashboard with figures, charts and tables, and your own pages in the same layout;
- access by role, per admin: see, edit or delete;
- optional, off until you enable them: AI apps that write drafts (MCP), publishing workflow with history and preview, safe editing, media library, sources, comments, two-factor login, site search.

## Install

```bash
composer require ajroudsoftwares/admin-bundle
```

Then follow [Installation](docs/getting-started/installation.md): one config file, one route import, one access rule.

## Documentation

- [Documentation map](docs/index.md): every page with a one-line summary (also published as a website: https://ajroudsoftwares.github.io/admin-bundle/).
- [llms.txt](llms.txt): the same index for AI agents; [llms-full.txt](llms-full.txt) has everything in one file.
- [AGENTS.md](AGENTS.md): how to work on the bundle (commands, rules, playbooks).

## Requirements

PHP 8.5, Symfony 8.1 with AssetMapper, a firewall that logs admins in.

## License

[MIT](LICENSE). Bootstrap's CSS is included under its own MIT license (`assets/vendor/bootstrap/LICENSE`); the icons are [Bootstrap Icons](https://icons.getbootstrap.com) (MIT).
