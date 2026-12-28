---
title: Comment on content
summary: Let the team comment on a record, on one of its fields or on a passage of its text, answer, and mark comments as resolved.
applies_to: 0.7
related: [how-to/publish-content.md, how-to/edit-together.md, how-to/connect-ai-apps.md, reference/admin-class.md]
---

# Comment on content

**Result:** a reviewer selects a sentence of the Arabic text, writes what is wrong with it, and the writer answers and resolves it. Nothing of this is on the site.

## 1. Turn it on

```yaml
# config/packages/ajroud_admin.yaml
ajroud_admin:
    comments: true
```

```php
public function configure(AdminConfig $config): void
{
    $config->comments();
}
```

Create the table (`admin_comment`):

```bash
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

## 2. Use it

On the record's page, select words in a text and press *Comment on the selection*, or choose a field in the form at the bottom, or leave it on the whole record. The commented passages are highlighted in the text. Open comments are listed above the edit form too.

| Action | Who |
|---|---|
| Read, comment, answer, resolve, reopen | Those who see the record **and** may edit or publish records of this admin |
| Delete | The author of the comment; what an AI app wrote, any of them |

Deleting a comment deletes its answers. Deleting the record deletes its comments.

## AI apps

[Connected apps](connect-ai-apps.md) with access to the admin get `<admin>_comments`, and `<admin>_comment` when they may write drafts: they can point at a passage without changing it. Comments show the name of the app. An app cannot resolve or delete one.

## Limits

- A comment keeps the words it was about. When the text changes, the words stay in the comment and the highlight goes away.
- Highlights need a browser with the CSS Custom Highlight API; without it the passage is only quoted.
- Nobody is notified: open comments are seen on the record.
- Open comments do not stop a publication.
- Two admins of the same entity have separate comments.
