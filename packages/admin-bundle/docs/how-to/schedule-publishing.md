---
title: Schedule publishing
summary: Choose when a record goes online or offline, in each language, and run the command that does it on time.
applies_to: 0.7
related: [how-to/publish-content.md, how-to/keep-revisions.md, reference/php-api.md, reference/console-commands.md]
---

# Schedule publishing

**Result:** a reviewer plans a guide for Monday at 8:00 in English and Wednesday in Arabic, and closes the laptop.

## 1. Allow it

It is part of the [workflow](publish-content.md):

```php
$config->publishing('status')->perLanguage()->schedulable();
```

Create the table (`admin_schedule`) with a migration, as for the rest of the module.

## 2. Run it

Nothing happens by itself: something must look at the clock. With cron, every five minutes:

```
*/5 * * * * php /srv/app/bin/console admin:publishing:run --env=prod
```

From a scheduler of your own, call the service:

```php
public function __construct(private Schedules $schedules) {}

$this->schedules->run(); // how many were done
```

A publication is as late as the next run. Two runs at once are safe: each publication is taken by one of them.

## 3. Plan

The record's page shows a **Planned** card to those who may publish: what, in which language, when. The time is the server's (`date.timezone`), which the card names. Going online and going offline can both be planned.

At that time the record is checked as if someone pressed the button: validation group `publish`, guards of the workflow, `beforeSave()` and `afterSave()`. What is published is the record as it is then: those who may publish can still correct it. A change by anyone else cancels the publication and sends the record [back to review](publish-content.md#3-say-who-may-publish). The history shows who planned it.

## When it cannot be done

| Situation | What happens |
|---|---|
| The record is not valid, or a guard refuses | It stays offline, and the card says why until somebody cancels the line |
| Someone who may not publish, or an AI app, changed the record | It stays offline, in review. The card says who changed it; read it again, then plan it again |
| Somebody already did it by hand | The line goes away |
| The record was deleted | The line goes with it |
| The command stopped halfway | The line stays without being tried again: check the record, then plan it again |

## Limits

- The right to publish is checked when it is planned, not when it happens. Cancel the plans of someone who should no longer decide.
- AI apps can neither plan nor cancel; what they change cancels a planned publication, as above. Going offline as planned is never cancelled this way.
