# Skills for buyers

Claude Code skills written for a customer's own install (not for ajroudsoftwares.tn, whose skills live in `.claude/skills/`).
The public repository ships them as `.claude/skills/` (docs/10-editions-plan.md §7). Each one reads the site URL from `SUITE_URL` and the data API token from `SUITE_API_TOKEN` in `.env.local` (gitignored), so nothing secret is typed in a chat.

| Skill | Use |
|---|---|
| [suite-install](suite-install/SKILL.md) | First install, with Docker or plain PHP |
| [suite-content](suite-content/SKILL.md) | Read or change content and business data through the data API |
| [suite-upgrade](suite-upgrade/SKILL.md) | Move to a new version safely (backup, migrations, check) |
| [suite-health](suite-health/SKILL.md) | Is the site up and healthy? |
