---
title: "0006: Documentation for people and AI agents"
summary: Why the docs have AGENTS.md and llms.txt entry points, one kind of page per question, tested examples and generated reference.
applies_to: 0.1
related: [concepts/design-rules.md]
---

# 0006: Documentation for people and AI agents

- **Status:** accepted, 2026-12-03
- **Context:** admin bundle documentation tends to mix tutorials and reference in long pages, with examples that drift from the code. AI coding agents make this worse: they copy outdated snippets confidently. Many users will reach the docs through an agent.
- **Decision:**
  - Entry points: `README.md` (people), `AGENTS.md` (agents working on the bundle), `llms.txt` and `llms-full.txt` (agents using it, shipped in the package).
  - Pages sorted by question: getting started, how-to, reference, concepts, decisions. Each has front matter (title, one-line summary, version, related pages).
  - Examples are real files in `docs/examples/`, copied into pages by `bin/docs-generate`, and loaded by the test app.
  - Reference pages are generated from the code where possible (configuration, routes, Twig blocks, translation keys).
  - `bin/docs-generate --check` runs in `composer check`: stale or invalid docs fail the build.
  - The website is GitHub Pages rendering `docs/` as is (`docs/_config.yml`, just-the-docs theme): no second source. (Built by a small Jekyll 4 workflow since [0008](0008-docs-site-jekyll-4.md), so Twig examples are not read as Liquid.)
- **Consequences:** every feature costs a recipe, a reference entry and an example. In return, docs stay true, and an agent finds the right page from one index.
