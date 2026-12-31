---
title: Import CSV files
summary: Let users create or update records from a CSV or Excel file with importable(), per-field rules, saved profiles and ready-made presets, a dry run, rejected lines to download and undo.
applies_to: 0.3
related: [how-to/create-an-admin.md, reference/admin-class.md, how-to/add-actions.md]
---

# Import CSV files

**Result:** an **Import** button next to Export on the list. The user uploads a CSV or Excel (`.xlsx`) file and, for each field, picks the column (or a fixed value) and optional transformation rules. They choose whether lines create or update records, save these settings as a profile for the next file, check every line in a dry run, and import. They can download the rejected lines with their problem to fix and re-import, and undo a recent import.

## 1. Turn it on

```php
public function configure(AdminConfig $config): void
{
    $config->importable();
}
```

The button and the page (`/admin/<name>/import`) need the create page: they follow its security attribute (`ADMIN_<NAME>_NEW`) and disappear when `Action::New` is disabled. The full example is [ArticleAdmin](../examples/src/Admin/ArticleAdmin.php).

## 2. What the file can contain

- One record per line, column names on the first line. Up to 2,000 lines and 2 MB.
- **CSV:** comma, semicolon or tab separated (detected), UTF-8 with or without BOM; Windows-1252 files (old Excel) are converted.
- **Excel (`.xlsx`):** the first visible sheet, recognised by its content whatever the file name. Dates come in as dates (`2026-12-31`, `2026-12-31 14:30`), numbers as typed (`1746.5`, never `1.7465E+3`), formulas as their last computed value; empty rows are skipped. Old `.xls` files must be saved as `.xlsx` or CSV first. `XlsxReader::read($path)` gives you the same header and rows in your own code.
- A column fills a field of the create form, except images, `children` and multiple relations. Columns are matched to fields by field name or label, ignoring case and accents; **Empty CSV template** and **Empty Excel template** give a file with the expected columns. Unused columns are listed under the mapping.
- Values are read leniently:

| Field type | Accepted |
|---|---|
| `date`, `datetime` | `2026-12-31`, `31/12/2026`, `31.12.2026`, an Excel serial number (`46022`), with `14:30` for date-times |
| `number`, `money`, `percent`, `integer` | `1234.5`, `1 234,50`, `1,234.50`, `19%` |
| `boolean` | `1`/`0`, `yes`/`no`, `true`/`false`, `oui`/`non`, `نعم`/`لا` (empty = unticked) |
| `choice` | the stored value or its label, any case |
| `relation` | the related record's id, or the text of its admin's first text field (a category's name…), any case |

## 3. Where each field comes from

Each field row has a source and a **Value or rules** box:

- **A column**: the box holds rules, applied in order and separated by `|`, for example `trim | map:Oui=>1;Non=>0`.
- **— fixed value —**: the box holds the value itself, the same for every line (a status, a currency, a category).
- **— ignore —**: the field keeps the form's default.

| Rule | Example | Does |
|---|---|---|
| `trim`, `upper`, `lower`, `capitalize` | `upper` | spaces and case |
| `digits` | `digits` | keeps only digits (phone numbers, tax ids) |
| `replace` | `replace:-=>/` | replaces a text |
| `regex` | `regex:^INV-=>` | replaces a regular expression |
| `map` | `map:Oui=>1;Non=>0;*=>0` | translates values, `*` for any other |
| `default` | `default:TND` | value when the cell is empty |
| `prefix`, `suffix` | `prefix:FR-` | adds text around a non-empty value |
| `append` | `append:City=>,\s` | adds another column of the line, with a separator (`\n` a new line, `\s` a space: spaces at the end of a rule are trimmed) |
| `part` | `part: =>1` | the Nth piece split on a separator (`-1` = last) |
| `multiply`, `divide` | `divide:100` | numbers (cents → units, 19 → 0.19) |
| `date` | `date:m/d/Y` | reads a date in that PHP format |
| `find` | `find:email` | finds the related record by that field instead of its id or name |

An unknown rule or a bad argument is reported before anything runs.

## 4. Create, update or both

**Lines** sets what a line does:

| Mode | A line matching an existing record | Another line |
|---|---|---|
| create new records | — (all lines create) | created |
| update existing records, create the others | updated | created |
| update existing records only | updated | rejected |
| create new records, skip existing ones | skipped | created |

Except for *create*, tick the fields that find existing records (**Existing records are found by**: a reference, an email, a tax id…; text, number, choice and relation fields). A line with an empty key is rejected. An update changes only the fields that have a source, and needs the edit permission (`ADMIN_<NAME>_EDIT`).

**An empty cell leaves the existing value** protects existing records from incomplete files: without it, an empty cell empties the field. It is ticked for a file mapped by hand; in settings and presets it is `"keepFilled": true` (off when absent). New records are not concerned.

**Create missing related records** creates a related record that is not found (a supplier, a client…) through its admin's create form, with the one known field, when the user may create such records in their own admin; otherwise the line is rejected.

## 5. Documents with lines

An admin with a `children` field whose records have their own admin (an invoice and its lines) can import both from one file, one row per line:

- **Each document has lines** picks the `children` field; its fields get their own sources and rules, like the document's.
- **Lines of the same document share** picks the column that groups rows (the invoice number). A row with the same value, or an empty one after a document's first row, belongs to that document; without a column, each row is a document with one line.
- The document's fields come from the first row of its group. Each line goes through the child admin's create form, with its parent set (the field the `children` field is mapped by) and, when the child has a `position` field without a source, numbered in file order.
- A document is saved with all its lines or not at all: one bad line rejects its whole group, and every line of the group goes to the rejected-lines file.
- Lines are added to the documents the import creates. In the update modes, an existing document gets its fields updated and keeps its lines.
- Undo deletes the lines, then the document.

The block is `import_lines`.

## 6. Profiles

The settings of the mapping step (sources, rules, mode, keys) can be saved under a name: **Save** in the profile bar. On the next upload, **Apply a saved profile** fills them in at once; columns the profile expects but the file lacks are listed. A profile can also be loaded, deleted, downloaded as JSON and uploaded back (to prepare a client's profiles in advance, or keep them in version control):

```json
{"admin": "article", "name": "Supplier X", "settings": {"fields": {"title": {"column": "Name", "value": null, "rules": "trim"}, "price": {"column": "Cost", "value": null, "rules": "multiply:2"}}, "mode": "upsert", "keys": ["title"], "createMissing": true}}
```

When no profile was chosen, the ready-made one that fits the file's column names (at least three of them, and more than half of the preset's) is proposed above the mapping, with a button to apply it.

To copy or rename a profile, load it and save it under another name.

### Presets

Ready-made profiles that ship with your app (*WordPress posts*, *Dolibarr third parties*, *Accountant: sales journal*) are listed apart in every profile select, import and export, and an export preset is in the list's Export menu. Users apply one as is, or adjust it: saving under the preset's name keeps their version, deleting that profile restores the preset.

Give them with a service implementing `ProfilePresetProvider` (autoconfigured). In import settings a column can list alternatives: the first one found in the file is used, ignoring case, accents and punctuation, so one preset fits the English and French exports of the same tool:

<!-- example: src/Import/ArticlePresets.php -->
```php
<?php

declare(strict_types=1);

namespace App\Import;

use AjroudSoftwares\AdminBundle\Import\ProfilePreset;
use AjroudSoftwares\AdminBundle\Import\ProfilePresetProvider;
use AjroudSoftwares\AdminBundle\Import\ProfileStore;

/** Ready-made profiles for articles: posts exported from WordPress in, a short list for a newsletter out. */
final class ArticlePresets implements ProfilePresetProvider
{
    public function presets(): iterable
    {
        yield new ProfilePreset('article', ProfileStore::IMPORT, 'WordPress posts', [
            'fields' => [
                // Alternatives: the first column found in the file is used (case and accents aside).
                'title' => ['column' => ['post_title', 'Title']],
                'status' => ['column' => ['post_status', 'Status'], 'rules' => 'lower | map:publish=>published;*=>draft'],
                'category' => ['column' => ['category', 'Categories']],
            ],
            'mode' => 'upsert',
            'keys' => ['title'],
        ], 'CSV from WP All Export or the WordPress exporter');

        yield new ProfilePreset('article', ProfileStore::EXPORT, 'Newsletter', [
            'columns' => [['path' => 'title', 'title' => 'Title'], ['path' => 'category.name', 'title' => 'Section']],
            'format' => 'xlsx',
        ], 'Titles and sections, for the newsletter');
    }
}
```

Or keep them as files: register a `PresetDirectory` with a folder of profile files, in the format the profile bar downloads (add `"kind": "export"` and an optional `"description"`):

```php
$services->set('app.presets', PresetDirectory::class)->arg('$directory', '%kernel.project_dir%/config/presets');
```

## 7. History and undo

Each import that changed something is recorded (who, when, file, profile, counts, and what it changed). The upload page lists the recent ones; **Undo** deletes the records the import created (related records created on the fly included) and puts back the previous values of the records it updated. A record changed since the import, or still used by another record, is kept, and the message says how many. Undoing updates needs the edit permission.

Profiles and history live in the user's session by default. To keep and share them, alias the two interfaces to your storage (it can fall back to `SessionExchangeStore` until its tables exist):

```yaml
# config/services.yaml
AjroudSoftwares\AdminBundle\Import\ProfileStore: '@App\Exchange\DoctrineExchangeStore'
AjroudSoftwares\AdminBundle\Import\ImportHistory: '@App\Exchange\DoctrineExchangeStore'
```

## 8. How lines are saved

Each line goes through the admin's form (create or edit): the same validation, the same defaults from `createEntity()`, and the `beforeSave()` / `afterSave()` hooks of the admin and its extensions (on import only). **Check every line** is an exact dry run: it runs everything, related records created on the fly included, in a database transaction that is rolled back, and tells how many lines would create, update or be skipped. **Import** saves the valid lines one by one, so an error on line 40 does not undo lines 1 to 39; a database error stops the import at that line. The file waits in the session between the steps.

**Download these lines** returns the rejected lines in the uploaded file's format (an `.xlsx` for an Excel file, otherwise a CSV with semicolons, UTF-8 with BOM) with a last *Problem* column: fix them in a spreadsheet and import that file.

## 9. Large files in the background

In the request, an import covers up to 2,000 lines (and 2 MB). Register a service implementing `BackgroundImports` and the page accepts files up to its `maxRows()` (and 10 MB): the check still covers the first 2,000 lines, and an import of more than `BackgroundImports::BACKGROUND_FROM` (300) lines goes to `start()` with an `ImportJob` (admin, table, settings, file, profile, user). The page lists `progress()` (a list of `ImportProgress`: lines done, counts, first rejected lines, failure) and reloads itself while one runs.

Your service decides where the import runs (after the response, a Messenger worker, a cron job). `ImportRunner` does the work:

```php
foreach ($this->runner->chunks($resource, $job->header, $job->rows, $job->settings, 100) as $part) {
    $result = $this->runner->run($resource, $job->header, $part, $job->settings, save: true); // lines numbered as in the file
    // save the progress and $result['changes'], then record an ImportRun in the ImportHistory at the end
}
```

`chunks()` keeps the lines of one document together. To synchronise with another system, pass `run()` a last argument `match: fn (int $row): ?object`, the record you already know for a row (from a table of external ids): it is used before the key fields, and the result's `records` gives the id of the record behind each row, to remember it. Flat rows only. Import forms carry no CSRF token (the page checks its own), so `run()` works without a session.

The page template is `crud/import.html.twig` (blocks `import_upload`, `import_history`, `import_background`, `import_suggestion`, `import_profiles`, `import_mapping`, `import_lines`, `import_options`, `import_result`); override it like any other ([Override templates](override-templates.md)).
