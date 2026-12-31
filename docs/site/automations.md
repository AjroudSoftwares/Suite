---
title: Automations
nav_order: 11
description: Create follow-up tasks, assign deals and alert your team automatically in Ajroud Suite.
---

# Automations

Enterprise, module `automations`. In **Paramètres → Automations**, a rule says *when* something happens and *what* to do.

| When | Settings |
|---|---|
| A request arrives (contact or meeting) | |
| A deal reaches a stage | the stage, or none for any stage |
| A deal has not moved | the number of days; once for each stage it sleeps at |
| A quote is accepted | |

| Do | |
|---|---|
| Create a task | for the chosen person, or the owner of the deal or client; due after the days you set, with a link to the record |
| Assign | the deal, or the client of the accepted quote, to the chosen person (not for requests) |
| Send an email | to the chosen person, with a link to the record |

Rules never write to your clients. They apply right after the change; sleeping deals are looked for every hour. During an import, a rule applies to 20 records at most.
