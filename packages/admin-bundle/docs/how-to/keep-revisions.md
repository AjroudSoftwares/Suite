---
title: Keep revisions
summary: Keep the last versions of each record, see who changed what and when, compare two versions word by word and bring an old one back.
applies_to: 0.6
related: [how-to/publish-content.md, how-to/upload-images.md, reference/admin-class.md, decisions/0011-publishing-in-the-bundle.md]
---

# Keep revisions

**Result:** a **History** button on each guide lists its versions with their author, shows what each one changed, and restores one.

## 1. Turn it on

It is part of the publishing module, but works without a workflow:

```yaml
# config/packages/ajroud_admin.yaml
ajroud_admin:
    publishing: true
```

<!-- example: src/Admin/GuideAdmin.php -->
```php
<?php

declare(strict_types=1);

namespace App\Admin;

use AjroudSoftwares\AdminBundle\Attribute\AsAdmin;
use AjroudSoftwares\AdminBundle\Block\BlockType;
use AjroudSoftwares\AdminBundle\Config\AdminConfig;
use AjroudSoftwares\AdminBundle\Field\Fields;
use AjroudSoftwares\AdminBundle\Resource\Admin;
use App\Entity\Guide;

#[AsAdmin(Guide::class, label: 'Guides', singular: 'guide', icon: 'bi:journal-text', group: 'Content')]
final class GuideAdmin extends Admin
{
    public function fields(Fields $fields): void
    {
        $fields->id();
        $fields->text('title');
        $fields->choice('status', []); // where the state is shown; only the workflow changes it
        $fields->integer('minutes')->editableInList();
        $fields->image('cover');
        $fields->richText('body');
        $fields->blocks('extras', [...BlockType::builtIn(), new BlockType('steps', 'Steps', ['items' => BlockType::LONG_TEXT], ['items' => 'One step per line'])]);
    }

    public function configure(AdminConfig $config): void
    {
        $config->defaultSort('id', 'ASC')->importable();
        // Draft, in review, approved, published; English can be online while Arabic is still a draft.
        $config->publishing('status')->perLanguage()->schedulable();
        $config->revisions(keep: 20);
        $config->sources(); // texts cite them with [^1]
        $config->comments(); // the team discusses the text in the admin
        $config->siteSearch(['title', 'body', 'extras']); // only what is published, in each language
        $config->safeEditing(); // keeps unsaved text, and two writers from overwriting each other
        $config->preview('app_guide', static fn (Guide $guide, string $locale): array => ['id' => $guide->getId(), '_locale' => $locale]);
    }
}
```

Then create the table (`admin_revision`):

```bash
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

`keep` is the number of versions kept for each record, 50 by default. `except` names fields that must not be stored, such as private notes: `revisions(except: ['notes'])`. Password inputs never are.

## 2. What adds a version

| Change | Author shown |
|---|---|
| Create and edit forms, quick edits in the list, imports and their undo, custom actions, transitions | the user |
| A change made by an [AI app](connect-ai-apps.md) | the app, with a robot icon, and the user it acts for |
| A change that waited and was accepted | the one who accepted it, and who (or which app) proposed it |
| A change made elsewhere (a script, SQL) | "Outside the admin", added with the next change made in the admin |

The first change also stores the version found before it. Saving without changing anything adds nothing.

For changes made by your own code, add the version yourself, after the flush:

```php
public function __construct(private Revisions $revisions) {}

$guide->setMinutes(12);
$manager->flush();
$this->revisions->record($guide, 'Nightly job');
```

## 3. Compare and restore

The page compares a version with the one before it, or with the record as it is now. It shows the fields of the edit form, in every language, and the states.

**Restore** opens the edit form filled with the old values. Nothing changes until you save, and saving adds a new version: no version is ever overwritten. The state stays what it is, so restoring a text does not publish it. Someone who may not publish can propose an old version of a published record; it waits like any change of theirs, without its images.

Whoever may open the record's page may read its history. Restoring needs the right to edit.

## Limits

- Images of old versions are kept on disk until no version needs them.
- Values are stored as the form holds them. A field removed from the admin is ignored when an old version comes back; a relation to a deleted record comes back empty.
- Lines of a document (a `children` field) belong to their own admin and have their own history.
- Deleting a record deletes its history.

## Common errors

- **"add publishing: true under ajroud_admin":** the admin calls `revisions()` while the module is off.
- **"No admin of … calls revisions()":** `Revisions::record()` got a record whose admin keeps no history.
