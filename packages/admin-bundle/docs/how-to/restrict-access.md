---
title: Restrict access
summary: Open only some admins to a role, to see, edit or delete, with the ajroud_admin.access setting; the rest stays closed.
applies_to: 0.4
related: [how-to/add-actions.md, how-to/create-an-admin.md, reference/admin-class.md]
---

# Restrict access

**Result:** a salesperson works on clients and quotes and only looks at invoices, while the full administrator keeps everything.

## 1. Say what each role opens

```yaml
# config/packages/ajroud_admin.yaml
ajroud_admin:
    role: ROLE_ADMIN            # opens everything
    access:
        ROLE_SALES:
            edit: [client, quote]
            view: [invoice]
            delete: [quote]
```

| Level | Opens |
|---|---|
| `view` | The list, the detail page, exports, and actions marked `readOnly` |
| `edit` | The same, plus creating, changing (forms, in the list, imports) and running the admin's actions |
| `delete` | The list and detail page, plus deleting one or several records |
| `publish` | The list and detail page, plus putting records online and taking them off ([Publish content](publish-content.md)) |

Names are those of the admins (`php bin/console admin:debug` lists them). A name that does not exist is ignored, so the setting can mention the admins of an optional bundle. A user with several roles gets what each one opens. An admin the setting does not mention stays closed, a new one included.

The firewall must let the role reach the prefix:

```yaml
# config/packages/security.yaml
security:
    role_hierarchy:
        ROLE_SALES: [ROLE_USER]
    access_control:
        - { path: ^/admin, roles: ROLE_USER }
```

The dashboard needs `ajroud_admin.role`: other users land on the first admin they may open.

## 2. Mark the actions that change nothing

An action needs the `edit` level. When it only shows or downloads something, say so:

```php
#[AsAction(icon: 'bi:printer', readOnly: true)]
public function print(Invoice $invoice): ActionResult
```

To ask for more than the level, for example when an action of one admin creates a record of another, use `role`: `#[AsAction(role: 'ADMIN_INVOICE_NEW')]`.

## 3. Check it in your own pages

The same attributes work everywhere: `#[IsGranted('ADMIN_INVOICE_INDEX')]` on a controller, `is_granted('ADMIN_INVOICE_EDIT')` in Twig, `->withRole('ADMIN_INVOICE_INDEX')` on a menu item, `->role('ADMIN_INVOICE_INDEX')` on a widget.

## Records of another record

On a record a user may only see, the tables of its children have no edit, delete or add button. The child's own admin still follows its own level: when lines belong to several kinds of documents, refuse the others in `beforeSave()` or limit `query()`.

## Common errors

- **403 on every page:** the firewall's `access_control` asks for `ROLE_ADMIN` on the prefix.
- **An action disappeared for a role:** the role has the `view` level; give it `edit`, or mark the action `readOnly`.
