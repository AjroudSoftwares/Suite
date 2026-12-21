---
title: Profile files
parent: Import and export
nav_order: 1
description: The JSON format of import and export profiles, every transformation rule, and how to ship your own ready-made profiles.
---

# Profile files
{: .no_toc }

A profile is a JSON file holding the settings of an import or an export. The profile bar of the import and export pages downloads and uploads them. A file put in `config/presets/` becomes a ready-made profile for everyone. An AI agent can write profiles too: in Enterprise it saves them with `build_import_profile`.

1. TOC
{:toc}

## The file

```json
{
  "admin": "client",
  "kind": "import",
  "name": "Old CRM: customers",
  "description": "Customers exported from the old CRM (CSV, French titles)",
  "settings": { }
}
```

| Key | Meaning |
|---|---|
| `admin` | The admin it applies to: `client`, `supplier`, `product`, `expense`, `invoice`, `quote`… (the name in the admin's URL, `/admin/client`) |
| `kind` | `import` or `export` |
| `name` | Shown in the profile lists. A saved profile with the same name replaces a preset; deleting it brings the preset back |
| `description` | Shown under the name (presets only) |
| `settings` | Import settings or export settings, below |

## Import settings

```json
{
  "fields": {
    "username": { "column": ["Nom", "Raison sociale", "Name"] },
    "email": { "column": "E-mail", "rules": "trim | lower" },
    "devise": { "value": "TND" }
  },
  "mode": "upsert",
  "keys": ["email"],
  "createMissing": false
}
```

- **`fields`**: one entry per field to fill, by field name. Each entry has:
  - `column`: the column title, or a list of titles to try in order. Titles match ignoring case, accents and punctuation, so `e-mail` finds *Email*;
  - `rules` (optional): the transformation rules (below), separated by `|`;
  - or, instead of a column, `value`: the same value for every line.

  A field left out keeps the form's default.
- **`mode`**:
  - `create` adds every line;
  - `update` changes existing records only;
  - `upsert` creates or updates;
  - `skip` creates and leaves existing records alone.
- **`keys`**: the fields that find an existing record (email, reference, SKU, name). Every mode but `create` needs at least one.
- **`createMissing`**: when a line points to a related record that does not exist (a supplier on an expense), create it instead of rejecting the line.
- **`lines`** (documents with lines only): `{"field": "lines", "group": "Invoice number", "fields": { … }}`. It names the children field, the column that groups the rows of one document, and the line fields in the same format as `fields`.

For the field names, download a profile saved on the import page, or look at the presets in `config/presets/`. AI agents get them from `describe_import`.

## Rules

Rules apply in order, left to right, to the cell's text.

| Rule | Example | Does |
|---|---|---|
| `trim`, `upper`, `lower`, `capitalize` | `trim \| upper` | spaces and case |
| `digits` | `digits` | keeps only digits (phone numbers, tax ids) |
| `replace` | `replace:-=>/` | replaces a text |
| `regex` | `regex:^INV-=>` | replaces a regular expression |
| `map` | `map:Oui=>1;Non=>0;*=>0` | translates values; `*` is any other value |
| `default` | `default:TND` | value when the cell is empty |
| `prefix`, `suffix` | `prefix:FR-` | adds text around a non-empty value |
| `append` | `append:City=>,\s` | adds another column of the line, after a separator (`\n` a new line, `\s` a space) |
| `part` | `part: =>1` | the Nth piece, splitting on a separator (`-1` = the last) |
| `multiply`, `divide` | `divide:100` | numbers (cents → units, 19 → 0.19) |
| `date` | `date:m/d/Y` | reads a date in that format (`d` day, `m` month, `Y` year, `H:i` time) |
| `find` | `find:email` | finds the related record by that field, instead of its name or id |

Without rules:

- booleans read `1/0`, `yes/no`, `oui/non` and `true/false`;
- dates read `2026-12-31`, `31/12/2026` and Excel dates;
- choices read the value or its label;
- numbers read `1 200,50` as well as `1200.5`.

## Export settings

```json
{
  "columns": [
    { "path": "number", "title": "" },
    { "path": "prospect.username", "title": "Client" },
    { "path": "lines.description", "title": "" }
  ],
  "format": "xlsx",
  "delimiter": ";",
  "encoding": "UTF-8",
  "decimal": ",",
  "dateFormat": "d/m/Y",
  "header": true,
  "period": { "field": "sentAt", "range": "last_month", "from": null, "to": null }
}
```

- **`columns`**: in order.
  - `path` is a field, a field of a related record (`prospect.email`) or a field of the lines (`lines.unitPrice`). A lines column gives one row per line.
  - `title` renames the column; empty keeps the label.
- **`format`**: `csv`, `xlsx` or `json`.
- **CSV options**:
  - `delimiter`: `;`, `,` or a tab;
  - `encoding`: `UTF-8` or `Windows-1252` (older Excel);
  - `decimal`: `,` or `.`;
  - `dateFormat`: `Y-m-d`, `d/m/Y`, `m/d/Y` or `d.m.Y`;
  - `header`: whether the first row holds the titles.
- **`period`**: limits the rows to a date field.
  - `range` is one of `all`, `today`, `this_week`, `last_7_days`, `this_month`, `last_month`, `last_30_days`, `this_quarter`, `last_quarter`, `this_year`, `last_year`, or `custom` with `from` and `to` (`YYYY-MM-DD`).
  - The list's own filters apply on top when you export from a filtered list.

## Ship your own presets

Put the files in `config/presets/` (one profile per file, any name ending in `.json`). They appear in the profile lists of every install that has them, apart from the saved profiles, and anyone can adjust one and save it under the same name. We prepare a client's profiles this way before delivery: download them from the profile bar once they work, and add the files to the install.
