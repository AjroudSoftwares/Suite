---
title: Export with profiles
summary: Let users choose export columns (related fields too), format, encoding and period, save them as profiles, and run them from the list or a command.
applies_to: 0.3
related: [how-to/import-csv.md, reference/twig-functions.md, reference/php-api.md]
---

# Export with profiles

**Result:** the list's **Export** button becomes a menu: *The list as CSV* and *The list as Excel* (quick exports of the list's columns), one entry per saved export profile, and *Choose columns and format…*, which opens the export page (`/admin/<name>/export/custom`). Every admin has it; it needs the list permission.

## 1. The export page

- **Columns, in order:** any field of the admin, and the fields of a related record (`client.email`, `category.name`), each with the title it gets in the file. Number the rows to reorder them; *— remove —* drops one; the empty rows add columns.
- **One row per child:** a column of a `children` field (`lines.description`, *Lines › Description*) exports one row per child record, the parent's columns repeated (an invoice line by line); a parent without children gives one row with those columns empty.
- **Format:** CSV, Excel (`.xlsx`) or JSON. Excel keeps numbers, booleans and dates typed (in the chosen date format), bolds and freezes the title row with filter buttons, and never reads a text as a formula. For CSV: separator (`;`, `,`, tab), encoding (UTF-8 with a BOM, or Windows-1252 for old Excel), decimal separator, date format (`2026-12-31`, `31/12/2026`, `12/31/2026`, `31.12.2026`), column titles on the first line or not. JSON keeps numbers and booleans typed.
- **Period:** on a date field, *this month*, *last month*, *this quarter*, *last year*, *from … to …*… The period is computed when the export runs, so a saved "last month" profile always exports the previous month.
- **List filters:** opened from the list, the page keeps its search and filters; untick *Only the records of the list* to export everything.
- **Preview** shows the first ten lines; **Download** gives the file (up to 10,000 records).

## 2. Profiles

The same profile bar as the import ([Import CSV files](import-csv.md)): save the page's settings under a name, load or delete one, download it as JSON and upload it back. A saved profile appears in the list's Export menu and downloads at once, with the list's current search and filters.

Profiles go through `ProfileStore` (kind `ProfileStore::EXPORT`), in the session by default; alias it to your storage to share them.

Your app can ship ready-made export profiles (an accountant's journal, a partner's format): see [presets](import-csv.md#presets).

## 3. From your code

`ProfileExporter::export()` runs a profile anywhere (a console command, a scheduled job, an API):

```php
$file = $exporter->export('invoice', $profiles->load('invoice', ProfileStore::EXPORT, 'Accountant') ?? [], ['q' => 'paid']);
file_put_contents($file->filename, $file->content);
```

A fourth argument adds conditions to the query, for example to export only what changed since the last run:

```php
$file = $exporter->export('invoice', $settings, refine: static function (QueryBuilder $qb, string $alias) use ($since): void {
    $qb->andWhere($alias . '.updatedAt >= :since')->setParameter('since', $since);
});
```

The page template is `crud/export.html.twig` (blocks `export_columns`, `export_options`, `export_preview`); the list's menu is in `crud/index.html.twig` (`admin_export_profiles()`, `admin_custom_export_path()`).
