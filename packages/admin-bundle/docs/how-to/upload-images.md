---
title: Upload images
summary: Add an image field (upload, replace, remove, thumbnail) and choose where files are stored with the FileStorage interface.
applies_to: 0.1
related: [how-to/create-an-admin.md, reference/field-types.md, reference/configuration.md, reference/php-api.md]
---

# Upload images

**Result:** a file input with the current image and a "remove" checkbox in forms, a thumbnail in the list, a larger preview on the detail page. Replaced and removed files, and those of deleted records, are deleted from the storage.

## 1. A string column for the file

The entity keeps what the storage returns, a path by default. A nullable string column is enough:

```php
/** Path of the cover image, relative to public/ (what FileStorage returns). */
#[ORM\Column(length: 255, nullable: true)]
private ?string $cover = null;
```

## 2. The field

```php
$fields->image('cover');                    // files go to the "article" folder (the admin's name)
$fields->image('image', folder: 'projects');
```

Accepted: JPEG, PNG, WebP, GIF, AVIF, 8 MB at most (the file is checked as an image, not only by its extension). The full example is [ArticleAdmin](../examples/src/Admin/ArticleAdmin.php).

## 3. Where files go

By default, files are stored under `public/uploads/<folder>/` with a unique ASCII name (`2026-12-04-roof-3f2a1c.webp`), and the column gets `uploads/<folder>/<name>`, ready for `asset()` in your site's templates. Change the folder with `ajroud_admin.uploads_directory`.

To store files elsewhere (an existing upload service, cloud storage), implement `FileStorage` and alias it:

```php
use AjroudSoftwares\AdminBundle\Upload\FileStorage;

final readonly class MediaStorage implements FileStorage
{
    public function __construct(private UploadService $uploads, private Packages $packages) {}

    public function store(UploadedFile $file, string $folder): string { return $this->uploads->uploadImage($file, $folder); }
    public function delete(string $value): void { $this->uploads->deleteImage($value); }
    public function url(string $value): string { return $this->packages->getUrl($value); }
}
```

```yaml
# config/services.yaml
AjroudSoftwares\AdminBundle\Upload\FileStorage: '@App\Admin\MediaStorage'
```

## Rules

- `delete()` must ignore values it does not own: the admin calls it with whatever the column held.
- The old file is deleted only after the new value is saved, so a failed save never loses the current image; the files uploaded with a failed save are deleted.
- Deleting a record deletes its files once the database delete succeeded: on the delete page, with *Delete selected* and when an import is undone. Records Doctrine removes with it (`cascade: ['remove']`) count too; rows the database removes on its own (`onDelete: 'CASCADE'`) don't, as Doctrine never sees them.
- A file is kept while another record uses it in an image field of any admin, even a record hidden by a Doctrine filter (soft delete). A file mentioned only elsewhere, such as in the HTML of a rich text, does not count as used.
- With the [media library](media-library.md), uploaded files stay until they are deleted there.
- `delete()` may throw: the error is logged (level `error`, with the file) and the user's delete or save still succeeds.
- The list filter of an image field is "has an image / has none".

## Delete records from your own code

Doctrine's `flush()` alone leaves the files. Use the `RecordFiles` service in your actions, commands and services:

```php
use AjroudSoftwares\AdminBundle\Upload\RecordFiles;

public function __construct(private EntityManagerInterface $entityManager, private RecordFiles $files) {}

public function forget(Article $article): void
{
    $this->entityManager->remove($article);
    $this->files->flushDeletions($this->entityManager); // instead of flush()
}
```

Call it outside a transaction of your own: a file cannot come back if you roll back later.

## Common mistakes

- **"The file is not a valid image":** the file is not one of the accepted types, or is corrupted.
- **Broken thumbnails:** `url()` must return a URL the browser can load; with the default storage, the `public/` folder must be the web root.
- **Upload limits:** PHP's `upload_max_filesize` and `post_max_size` must allow 8 MB.
