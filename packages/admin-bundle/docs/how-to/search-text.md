---
title: Search text
summary: How the list search, autocomplete and text filters compare text (case, Arabic vowel marks, wildcards), and how to use the same search in your own queries.
applies_to: 0.4
related: [how-to/create-an-admin.md, how-to/translate-fields.md, reference/php-api.md]
---

# Search text

**Result:** a search finds a record when one of its searchable fields, or a translation, contains the text. Nothing to configure.

## What matches

| Typed | Finds | Why |
|---|---|---|
| `article` | `Article 01` | Case is ignored (on SQLite, only for unaccented letters unless the search has Arabic letters) |
| `موسى` | `مُوسَى`, `مـوسى` | Vowel marks, Quranic signs and tatweel are ignored, in the typed text too |
| `ابراهيم` | `إِبْرَاهِيمَ` | `أ إ آ ٱ` match `ا` |
| `موسي` | `موسى` | `ى` matches `ي` |
| `مكتبه` | `مكتبة` | `ة` matches `ه` |
| `50%`, `a_b` | exactly those characters | `%` and `_` are not wildcards |

The text in the database is never changed: only the compared form is simplified, inside the query. It works on SQLite, MySQL 8 and PostgreSQL without an extra column.

## In your own queries

`TextSearch` gives the same comparison to a repository or a page of yours:

```php
use AjroudSoftwares\AdminBundle\Datagrid\TextSearch;

$query = $entityManager->createQueryBuilder()->select('a')->from(Article::class, 'a');
if (TextSearch::bind($query, 'text', $request->query->getString('q'))) {
    $query->andWhere(TextSearch::contains($query, 'a.title', 'text'));
}
```

## Cost

A "contains" search reads every row, whatever the language. A search with Arabic letters also simplifies each value as it reads it: on 100,000 records, about half a second for one short field, and three seconds for three translated fields with long texts, instead of under a second. Other searches run the same query as before. If that is too slow for your table, restrict the search to fewer fields with `->searchable(false)`: long texts cost the most.

## Common mistakes

- **A list field (JSON column) with Arabic items is not found:** Doctrine stores JSON with escaped characters, so its text cannot be compared.
- **On SQLite:** the connection must use the `pdo_sqlite` or `sqlite3` driver, because the comparison is a PHP function registered on it.
