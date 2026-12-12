---
name: suite-health
description: Check that an Ajroud Suite site is up and healthy (pages, health endpoint, backups, licence, exposed files). Use when the user asks whether their site works, after an install, an upgrade or a deploy.
---

# Health check

`SITE=$(grep '^SUITE_URL=' .env.local | cut -d= -f2-)`. Read-only; report a table check / expected / actual.

```bash
for u in /fr /en /ar /fr/services /fr/contact /sitemap.xml /health; do
  curl -s -o /dev/null -w "$u: %{http_code}\n" --max-time 30 "$SITE$u"; done          # all 200
curl -s "$SITE/health"                                                                  # status ok; database, disk, backup
for u in /.env /.git/config /composer.json /var/data/db.sqlite /AGENTS.md; do
  curl -s -o /dev/null -w "$u: %{http_code}\n" --max-time 20 "$SITE$u"; done           # all 404
curl -sI "$SITE/fr" | grep -iE '^(strict-transport-security|x-content-type-options|x-frame-options):'
```

- A 500 right after a restart or upgrade: wait two minutes and retry before calling it broken.
- `/health` not ok: say which part (database, disk, backup age, storage) and suggest the fix; logs are in admin → Paramètres → Logs.
- Any sensitive file answering 200: the web server's document root is not `public/`. Say so first.
