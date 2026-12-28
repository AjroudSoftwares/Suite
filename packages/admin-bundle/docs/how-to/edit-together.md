---
title: Edit together
summary: Keep what is typed until it is saved, see who else has a record open, and stop two people from overwriting each other.
applies_to: 0.7
related: [how-to/keep-revisions.md, how-to/create-an-admin.md, reference/admin-class.md]
---

# Edit together

**Result:** a closed tab or a lost connection no longer loses text, and nobody replaces somebody else's change without knowing it.

## 1. Turn it on

```yaml
# config/packages/ajroud_admin.yaml
ajroud_admin:
    editing: true
```

Then ask for it in each admin that needs it:

```php
public function configure(AdminConfig $config): void
{
    $config->safeEditing();                 // autosave and warnings
    // $config->safeEditing(autosave: false);  // warnings only
}
```

Create the table (`admin_open_form`):

```bash
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

## 2. What people see

| Situation | What happens |
|---|---|
| Typing in the form | The text is kept on the server a few seconds later. The record does not change. |
| Coming back after closing the page | "You typed something here on …": bring it back, or discard it. Only its author sees it. |
| Somebody else has the record open | "Leila has this open too." It goes away about a minute after they leave. |
| Two people changed different fields | Both changes are kept. |
| Two people changed the same field | Nothing is saved: the page lists the fields and keeps the second person's text. Saving again replaces the first one's. |

With [`revisions()`](keep-revisions.md), the message says who made the other change, and the replaced text can be restored.

## Limits

- Files and passwords are never kept.
- Unsaved text is deleted after 30 days, when it is saved, or with its record.
- When the same person has a record open in two tabs, the last text typed is the one kept.
- Quick edits in the list, imports and AI apps change one record at once, without a form left open: they are not warned. A form open meanwhile is.
- Rich text is compared as a whole: two people in the same text is always a conflict.

## Common errors

- **"add editing: true under ajroud_admin":** the admin calls `safeEditing()` while the module is off.
- **Your own `crud/form.html.twig`:** without the hidden `_version` input nothing is compared. Extend the bundle's template, or copy the `form_editing` block and that input.
