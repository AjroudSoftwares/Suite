---
title: "0008: Docs website built with Jekyll 4 by a workflow"
summary: Why the docs website is built by a GitHub Actions workflow with Liquid turned off, instead of GitHub Pages' own Jekyll 3 build.
applies_to: 0.1
related: [decisions/0006-docs-for-people-and-agents.md]
---

# 0008: Docs website built with Jekyll 4 by a workflow

- **Status:** accepted, 2026-12-06. Amends [0006](0006-docs-for-people-and-agents.md) ("no build step of ours").
- **Context:** GitHub Pages' built-in build (Jekyll 3) runs every Markdown page through Liquid. Twig uses the same `{% %}` and `{{ }}` delimiters, so the first Twig example (`{% extends %}`) failed the build. Jekyll 3 cannot turn Liquid off; `{% raw %}` around every example would show up in the files people and agents read on GitHub and in `vendor/`.
- **Decision:** `.github/workflows/pages.yml` builds `docs/` with Jekyll 4 (`docs/Gemfile`, just-the-docs) and `render_with_liquid: false` for every page, then publishes it with the official Pages actions. Repository setting: Pages → Source: GitHub Actions.
- **Consequences:** the Markdown stays the single source, untouched. Pages can never use Liquid (they don't need it). One small workflow to keep; it runs only when `docs/` changes.
