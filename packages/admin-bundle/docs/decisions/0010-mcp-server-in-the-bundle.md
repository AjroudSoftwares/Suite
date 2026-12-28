---
title: "0010: An MCP server inside the bundle, off by default"
summary: Why AI apps connect through the bundle's own MCP and OAuth server, act through the admin's forms, and hold changes to public records for a person.
applies_to: 0.5
related: [how-to/connect-ai-apps.md, concepts/design-rules.md, decisions/0002-no-satellite-bundles.md]
---

# 0010: An MCP server inside the bundle, off by default

- **Status:** accepted, 2026-12-25.
- **Context:** AI apps connect to sites with the Model Context Protocol and OAuth 2.1. An admin already knows the records, their fields, the validation and who may do what, which is what such tools need. Ajroud Suite had a working server of its own; its generic half is useful to every app.
- **Decision:**
  1. **In the bundle, not in a package of its own.** The tools need the bundle's internals (forms, list queries, access rules), and a second package would freeze them as public API. Off, it has no routes, no tables, no menu entry and no services.
  2. **Our own code, no dependency.** Same reason as [0002](0002-no-satellite-bundles.md). `symfony/http-client` and `symfony/rate-limiter` are optional.
  3. **Tools write through the edit form**, not through a serializer, so an app is held to the same rules as a person, including those added later.
  4. **Opt-in per admin, with a level for drafts.** An admin says what is public (`publicWhen()`); without an answer, everything is, and waits. A change to a public record is stored as the values the app sent, and applied by a person from the normal edit form.
  5. **No tool to delete.**
  6. **Both generations of the protocol:** 2026-07-28 (every request stands alone) and 2025-03-26 to 2025-11-25 (a conversation opened by `initialize`). The server keeps no session for either.
  7. **Apps identify themselves with a metadata document or by registering.** Tokens are opaque, stored as hashes, and bound to the server's address.
- **Consequences:** the bundle now has security code to maintain, tested in `tests/Functional/Mcp/`. A side-by-side comparison, a review queue and approval of changes that are already live are left to apps, which can add them through `AppsSection`, Doctrine events and their own tools. A new version of the protocol means a new line in `ProtocolVersion`.
