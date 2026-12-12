# Cloud (Enterprise)

Azure Blob storage for an install: uploads in Blob instead of the server disk, and off-site copies of the database. Community keeps uploads and backups on the local disk.

## What it adds

| Piece | Class / file |
|---|---|
| Uploads in Blob when `MEDIA_STORAGE=azure`: container `media` (anonymous blob read, visitors load images from Blob), `files` (private, admin file manager) | `src/AzureStorage.php`, implements core `App\Storage\CloudStorage` (`#[AsAlias]`) |
| Off-site database copies, gzipped, container `backups` (private), old copies pruned | `src/AzureOffsiteBackups.php`, implements core `App\Backup\OffsiteBackups` |
| Client for the storage account, from `AZURE_STORAGE_CONNECTION_STRING` | `src/AzureBlob.php` |
| `app:storage:copy`: copies existing uploads to Blob before switching `MEDIA_STORAGE` | `src/Command/StorageCopyCommand.php` |

## Settings

| App Setting | Effect |
|---|---|
| `AZURE_STORAGE_CONNECTION_STRING` | Storage account (access key). Turns on off-site backups (`app:sqlite --backup --offsite`, nightly WebJob, Paramètres → Sauvegardes). |
| `AZURE_BLOB_PREFIX` | Optional prefix of the containers (`acme-` gives `acme-media`, `acme-files`, `acme-backups`), so several installs share one storage account (Ajroud Suite Cloud). Lowercase letters, digits, hyphens, ending with `-`. |
| `MEDIA_STORAGE=azure` | Uploads go to Blob. Run `app:storage:copy` first. |

Procedure and account details: docs/02-deployment.md §4/§4b. Test locally with Azurite (Docker).

## What it needs from the app

- Core: `App\Storage\Storages` (asks `CloudStorage`), `App\Backup\DatabaseBackup` (asks `OffsiteBackups`), `/health` (`storage` check through both).
- Composer: `azure-oss/storage-blob`, `azure-oss/storage-blob-flysystem` (in the root `composer.json` until the module gets its own in E3).

## Tests

`modules/cloud/tests/CloudTest.php`: the module provides both interfaces; without settings everything stays local; the backups page names the setting.
