# Automations (Enterprise)

When something happens in the sales, do one thing. One rule, one action; no visual builder. For users: docs/community/site/automations.md.

| What | Where |
|---|---|
| Rules (Paramètres → Automations): what happens, what to do, for whom | `src/Backoffice/AutomationAdmin.php`, table `automation` |
| Which rules a change sets off, noted in the change's own transaction | `src/Trigger.php`, table `automation_run` |
| Doing it: after the response, or at the hourly tick, which also looks for sleeping deals | `src/Runner.php` |

- A rule applies at most 20 times per request or command, so an import does not make hundreds of tasks.
- A run is done once, even when it fails (logged). Runs are kept one year.
- What a rule does never sets off another rule: tasks and owners are not events.
- Nothing is ever sent to a client: emails go to the chosen user only.
