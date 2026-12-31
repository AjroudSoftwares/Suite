---
title: Import and export
nav_order: 5
has_children: true
description: Export all your data in one zip, import CSV files into the back office, import from Dolibarr or Invoice Ninja, or let your AI assistant import a spreadsheet.
---

# Import and export
{: .no_toc }

Your data stays yours. You can take all of it out at any time, and bring yours in from other tools.

1. TOC
{:toc}

## Export everything

Paramètres → Sauvegardes → **Tout exporter** downloads one zip. From the command line: `php bin/console app:export [file.zip]`.

| In the zip | What |
|---|---|
| `database.sqlite` | a consistent copy of the whole database: restore it, or open it with any SQLite tool |
| `data/<resource>.json` | every data API resource (clients, quotes, invoices, lines, expenses, products…) in the API's format |
| `data/<resource>.csv` | the same as a spreadsheet; translated texts as `title.fr`, `title.en`, `title.ar` columns |
| `uploads/` | images and files (up to 500 MB; the README lists what was skipped above that) |
| `README.txt` | what each file is |

It works in both editions, and needs no licence.

### Put it back, or move to another server

Install the suite there (same version or newer), then:

```bash
php bin/console app:restore suite-export.zip --check   # what is in it; changes nothing
php bin/console app:restore suite-export.zip
php bin/console app:migrate && php bin/console cache:clear
```

The file is checked first. An install that already holds records is refused, unless you add `--replace`; its database is backed up in both cases. Log in with the accounts of the restored install. Run it as the web server's user. Passwords typed in *Connectors* and *Webhooks* are encrypted with `APP_SECRET`: keep the same value, or type them again.

## Export what your accountant needs

Every list has an **Export** menu:

- **The list as CSV** and **The list as Excel**: the columns you see, with the list's search and filters.
- **Choose columns and format…**: pick and order the columns, including fields of related records (the client's email on an invoice, a product's SKU on a stock movement), and rename them as the other tool expects. Choose CSV (separator, UTF-8 or Windows-1252 for old Excel, decimal comma, date format), Excel `.xlsx` (real numbers and dates, bold frozen title row with filters) or JSON, and a period on a date field (*last month*, *this quarter*, *from … to …*). **Preview** shows the first lines.
- **Saved profiles**: save these settings as *Accountant*, *Monthly sales*… and they appear in the menu, one click to download. The period is computed when you click, so *last month* is always the previous month.
- **Ready-made for the accountant**, in Excel with dates as `31/12/2026`, for last month:
  - *Accountant: sales journal* on invoices (number, sent on, client, amount, VAT, currency, balance, due date, paid, status), and *line by line*;
  - *Accountant: purchases journal* on expenses, with the supplier's tax ID;
  - *Accountant: payments received* on payments, with their invoice.

  Load one on the export page to change it, then save it under its own name, or under the same name to replace it (deleting it brings the original back).

From the command line or a scheduled job: `php bin/console app:exchange:export invoice "Accountant: sales journal" --output=sales.xlsx`.

## Import a CSV or Excel file

Lists of clients, prospects, suppliers, products, stock movements, expenses, payments, deals, tasks and time entries have an **Import** button:

1. **Upload**:
   - A CSV as exported by Excel, LibreOffice or Google Sheets (comma, semicolon or tab, UTF-8 or Windows-1252), or an Excel `.xlsx` file (its first visible sheet; dates and numbers are read as typed).
   - It can be up to 2 MB and 2,000 lines.
   - The page offers a CSV or Excel template with the expected columns. Rejected lines come back in the same format as your file.
2. **Map**: for each field, pick a column (matched by name to start with), a fixed value for every line, or nothing. Optional rules clean the value on the way in, in order and separated by `|`:
   - `trim`, `upper`, `lower`, `capitalize`, `digits`;
   - `replace:-=>/`, `regex:^INV-=>`, `map:Oui=>1;Non=>0;*=>0`, `default:TND`, `prefix:`, `suffix:`;
   - `append:City=>, ` (adds another column), `part: =>1` (a piece of the value);
   - `multiply:0.01`, `divide:100`, `date:m/d/Y`;
   - `find:email` (finds the related record by another field).
3. **Choose what lines do**: create new records, update existing ones and create the others, update only, or create and skip existing ones. Existing records are found by the fields you tick (a reference, an email, a tax ID). Missing related records (a supplier, a client) can be created on the fly.
4. **Check**: an exact dry run. Everything runs and is then rolled back; it tells you how many lines would be created, updated or skipped, and lists the problems by line number.
5. **Import**: valid lines are saved through the same form as when you type them in, with the same rules. **Download these lines** gives the rejected lines with their problem in a last column: fix them in your spreadsheet and import that file.

**Profiles.** Save the settings of step 2 under a name (*Supplier X*, *Old ERP clients*) and pick that profile with the next file: the columns, rules and mode are filled in at once. Profiles are shared by every admin user. They can be downloaded as JSON and uploaded back, so we can prepare a client's profiles before delivery ([the file format and every rule](import-profiles.md)).

**History and undo.** The import page lists the recent imports (who, when, file, profile, counts). **Undo** deletes what an import created and puts back what it changed. A record someone edited since the import, or one still used elsewhere (a client on an invoice), is kept.

**Invoices, quotes and credit notes with their lines.** Most tools export one row per line, the document's number repeated (or only on its first row). Choose *Each document has lines*, then the column that groups the rows (the invoice number). The document's fields (client, dates, VAT) come from its first row; each row adds a line (description, quantity, unit price, product). The amount is the sum of the lines. A document is imported with all its lines or not at all, and the rejected-lines file keeps them together. Lines are added to new documents; an existing document keeps its lines.

**Export line by line.** On the export page, add a column of the lines (*Lines › Description*, *Lines › Unit price*): you get one row per line, the invoice's columns repeated, as accounting tools expect.

Booleans accept `1/0`, `yes/no`, `oui/non`, `true/false`. Dates accept `2026-12-31`, `31/12/2026` and Excel date numbers; use `date:` for anything else. Choices accept the value or its label. Percentages are written as in the form: `19` for 19 % VAT.

## From Dolibarr, Odoo, HubSpot, Salesforce, Shopify and others

The import's **Apply a saved profile** list has ready-made profiles for files exported from these tools. Pick one when you upload the file: every column is mapped, with its rules. Each profile knows the usual column titles, in French or English (and Odoo's technical names, from *I want to update data*). A column it cannot find is listed as missing; pick it by hand, then save the profile under your own name for the next file.

| From | Ready-made profiles | Imported into |
|---|---|---|
| Dolibarr (Tools → Exports) | *third parties → clients*, *third parties → suppliers*, *products and services*, *supplier invoices → expenses* | Clients, Suppliers, Products, Expenses |
| Invoice Ninja (Settings → Import \| Export, CSV) | *clients*, *products*, *vendors → suppliers*, *expenses* | Clients, Products, Suppliers, Expenses |
| Odoo (list → select → Export) | *contacts → clients*, *contacts → suppliers*, *products* | Clients, Suppliers, Products |
| HubSpot (Export view) | *companies → clients*, *contacts → prospects* | Clients, Prospects |
| Salesforce (report, or Data Export) | *accounts → clients*, *leads → prospects* | Clients, Prospects |
| Shopify (Export) | *customers → clients*, *products* | Clients, Products |
| WooCommerce (Products → Export) | *products* | Products |
| Google Contacts (Google CSV) | *→ prospects* | Prospects |

If you do not pick a profile, the one that fits the file is proposed. When a line updates an existing record, empty cells leave its values alone (untick the option to empty them).

- Clients, suppliers and products are matched to existing records (by email, name or SKU) and updated, so importing the same file again refreshes them.
- Addresses are built from the street, postal code and city columns.
- Expenses create their missing suppliers; their category starts as *Other*.
- Import clients before invoices and quotes; documents with lines are imported as described above.

Your own profiles can ship as files too: a profile downloaded as JSON and put in `config/presets/` appears in the list for everyone.

## Scheduled exports

Enterprise
{: .label .label-purple }

**Paramètres → Scheduled exports** sends an export on its own, every day, week or month at the hour you choose:

- pick the data and one of its export profiles (saved or ready-made, such as *Accountant: sales journal*);
- email it to your accountant or a partner (the file is attached), and/or save it in **Files** under a folder (in Azure Blob when the cloud module is on);
- **Only what changed** sends just the records created or changed since the last successful run, for a tool that syncs every night;
- **Skip when empty** sends nothing when there is nothing new.

Each schedule keeps its runs: when, how many rows, where the file went, or why it failed (a deleted profile, a missing recipient). **Run now** sends it at once, without moving the next scheduled time.

## Large files in the background

Enterprise
{: .label .label-purple }

Community imports up to 2,000 lines at once. With Enterprise, a file of up to 20,000 lines (10 MB) is checked on its first 2,000 lines, then imported in the background: the import page shows its progress, the counts and the rejected lines, and you can leave the page. It goes into the import history like any other, so it can be undone.

## Accounting journals

Enterprise
{: .label .label-purple }

**Paramètres → Accounting journals** gives your accountant entries ready to load into their software, not just lists:

- **Sales**: each sent invoice debits the client account and credits revenue and collected VAT; credit notes are reversed;
- **Purchases**: each expense debits the account of its category and deductible VAT, and credits the supplier;
- **Payments**: each payment debits the account of its method (bank, cheque, cash) and credits the client.

Every entry balances. The account codes and journal codes are yours to set on the same page (the defaults follow the French and Tunisian charts: 411, 706, 44571, 401, 44566, 512…). Download a period as Excel or CSV, or pick a journal in a **scheduled export**: a monthly schedule sends last month's journal on the 1st.

## With your AI assistant

Enterprise
{: .label .label-purple }

Give your connected AI app a CSV or Excel sheet and pick the **import_data** prompt. It uses the same import engine as the admin:

- maps the columns to the fields, with the rules your file needs (dates, decimals, choices), or picks a saved profile or preset;
- checks every line without saving and shows you what would be created, skipped or rejected, and why;
- after your OK, imports up to 2,000 lines, skipping the records you already have;
- offers to save the mapping as a profile, so next month you (or the AI) import the same kind of file in one step.

The AI only creates records this way, and each one awaits your review: a bad mapping is one *Reject* away, and the whole import can also be undone from the import page.
