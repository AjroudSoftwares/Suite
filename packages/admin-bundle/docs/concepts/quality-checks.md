---
title: Quality checks
summary: How the bundle checks accessibility, right-to-left pages, readable colors and speed with 100,000 records, on your computer or in a CI, and how to run the same checks on your admin.
applies_to: 0.7
related: [concepts/design-rules.md, how-to/customize-theme.md, how-to/search-text.md]
---

# Quality checks

| Command | Checks | Time |
|---|---|---|
| `composer check` | Code, tests and documentation. The tests open every kind of page in English and Arabic: names of inputs and buttons, order of headings, ids, language and direction. The stylesheet never says left or right | A few minutes |
| `composer screenshots` | Opens 9 pages in Chrome, in English and Arabic, light and dark, on a computer and on a phone. Fails when a page is wider than its window, something is outside it, or a text is too pale (WCAG AA). Pictures go to `var/screenshots` | About a minute |
| `composer performance` | Lists, searches, autocomplete and forms on 100,000 records, each with a time limit, and the memory | About a minute |

These are files of the repository, not of the Composer package: run them in a checkout of the bundle. `.github/workflows/quality.yml` runs the last two every week, by hand, and on pull requests that change what is on screen or the queries; nothing in them depends on GitHub.

## Compare pictures

Before a change of style, keep the pictures; after it, see what moved:

```bash
php tools/screenshots.php && mv var/screenshots var/before
php tools/screenshots.php --compare=var/before
```

Use the same computer: letters are drawn differently elsewhere, so no pictures are committed.

## Other databases

The tests use SQLite. To run them with another database, name an empty one (tried with PostgreSQL 17 and MySQL 8.0):

```bash
ADMIN_TEST_DATABASE_URL='pdo-pgsql://user:password@127.0.0.1:5432/admin_test?serverVersion=17&charset=utf8' vendor/bin/phpunit
ADMIN_TEST_DATABASE_URL='pdo-mysql://user:password@127.0.0.1:3306/admin_test?serverVersion=8.0.40&charset=utf8mb4' vendor/bin/phpunit
```

Every table of that database is deleted.

## Check your own admin

- `tests/AccessibilityRules.php` depends only on `symfony/dom-crawler`: copy it to your tests and give it the pages of your admins.
- `tools/layout-check.js` works in the console of any browser, on any page: the result is in `document.documentElement.dataset.layoutProblems`.

## What they do not see

A program finds missing names and pale texts, not whether a name helps. Try new pages with the keyboard alone and with a screen reader. Speed is measured on SQLite only.
