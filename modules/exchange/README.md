# Exchange (Enterprise)

Automated exports: an export profile (saved on an admin's export page, or ready-made in `config/presets`) runs on a schedule, and its file is emailed and/or saved in Files. Every run is kept; incremental schedules export only what changed since the last successful run. Large imports run in the background. Accounting journals turn sent invoices, expenses and payments into balanced entries with your account codes. Bank statements are matched to invoices and expenses. Community keeps the engine: export page, profiles, presets, `app:exchange:export` (docs/12).

## What it adds

| Piece | Class / file |
|---|---|
| Schedules (Paramètres → Scheduled exports): data and export profile, daily / weekly / monthly at an hour, recipients, Files folder, incremental, skip when empty, active; "Run now" | `src/Entity/ExportSchedule.php`, `src/Admin/ExportScheduleAdmin.php` |
| Run history (on each schedule): when, result (sent, nothing to export, failed), rows, file, where it went or the error | `src/Entity/ExportRun.php`, `src/Admin/ExportRunAdmin.php` |
| The run: `ProfileExporter::export()` with a `refine` closure for incremental (`updatedAt >= last success`, entities with `updatedAt` only), email with the file attached, file in `Storages::files()` (Azure Blob with the cloud module) | `src/ScheduledExports.php` |
| Every hour: due schedules run (a missed hour runs at the next tick, once) | `src/TickListener.php`, on the core's `App\Event\TickEvent` |
| Accounting journals (Paramètres → Accounting journals): sales (sent invoices and credit notes), purchases (expenses by category), payments (by method); account and journal codes saved per install; download a period as Excel or CSV | `src/Journals.php`, `src/Entity/AccountingSettings.php`, `src/Controller/JournalsController.php`, `src/JournalsMenuListener.php` |
| A schedule can send a journal instead of a profile: the previous day, week (from Monday) or month | `ExportSchedule::$journal`, `previousPeriod()` |
| Background imports: the bundle's import page hands imports above 300 lines (up to 20,000, files up to 10 MB) to `BackgroundImports`; they run after the response (`kernel.terminate`) 100 lines at a time, each part in a transaction with its progress, are listed with their progress on the import page and recorded in the import history (undo). An import cut short resumes at the next tick | `src/BackgroundImporter.php`, `src/Entity/BackgroundImport.php` (table written with plain SQL) |
| Bank statements (Billing → Bank): reads CSV, Excel, OFX and CAMT.053 files, keeps each movement once (a fingerprint, so statements may overlap), proposes the open invoice, unpaid expense or hand-typed payment that fits (amount 50, document number 40, name up to 20; ticked from 60 with 10 of lead), records what a person confirms and undoes it | `src/Bank/` (`StatementReader`, `BankMatcher`, `BankStatements`), `src/Entity/BankLine.php`, `src/Controller/BankController.php`, `src/BankMenuListener.php` |
| Table `exchange_bank_line` | `migrations/Version20261223150000.php` (until then the page only says so) |
| Tables `exchange_schedule`, `exchange_export_run` | `migrations/Version20261220120000.php` (Paramètres → Migrations; until then the tick skips) |
| Table `exchange_import` | `migrations/Version20261220160000.php` (until then imports run in the request, up to 2,000 lines) |
| Column `exchange_schedule.journal`, table `exchange_accounting` | `migrations/Version20261220140000.php` (until then the journals page uses the default accounts and cannot save) |

## What it needs from the app

- Core: `app:tick` run every hour (App Service WebJob `tick`, or the Docker entrypoint's loop), `App\Event\TickEvent`, `App\Storage\Storages`, the mailer (`MAILER_DSN`; emails go through the Messenger `async` transport like the others).
- Admin bundle: `ProfileExporter`, `ProfileStore` (profiles and presets), `ResourceRegistry`.

## Notes

- Times are the server's time zone. A manual run does not move the next scheduled time, but it counts as the last success for incremental exports.
- The first incremental run exports everything. Deleted records are not reported.
- Journal lines: a positive amount is a debit, a negative one a credit. Invoices count from their sending date (drafts are left out), expenses and payments from their date.
- A background import takes about 40 ms a line (each goes through the admin's form): 20,000 lines is about a quarter of an hour. Its records are blamed on the user who started it, also the part resumed by the tick.
- Bank page: needs the rights to create payments and edit expenses (administrators, accountants). A line whose payment or expense is deleted is to match again. CSV columns are told by their names (French, English, Arabic); add a bank's own names to `TableStatement::COLUMNS`. Bank fees and transfers between accounts: set them aside, or create the expense and it is proposed.
- A schedule whose profile was deleted fails with that reason in its history; the others still run.

## Tests

`tests/ExchangeTest.php`: next run times, a tick that emails and saves the file, an incremental run with nothing new, the admin pages. `tests/JournalsTest.php`: balanced entries with the right accounts, saving the accounts, a download, a monthly journal schedule. `tests/BackgroundImportTest.php`: 351 lines in the background with the rejected line, the history, the progress on the page, a resumed import. `tests/BankTest.php`: every file format, matching, recording, undo, the same statement twice.
