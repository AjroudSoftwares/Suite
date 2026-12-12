# MCP server and data API writes (Enterprise)

Lets AI agents (Claude Desktop, Claude Code, Cursor, any [Model Context Protocol](https://modelcontextprotocol.io) client) read and change the install's data: website content, requests, prospects, clients, quotes, invoices. The module also unlocks writing through the data API itself (`POST`/`PATCH`, read-only in the Community edition: `ApiWrites` provides `App\Api\ContentApiWrites`). The MCP server is a thin layer over the data API ([docs/08-content-api.md](../../docs/08-content-api.md)): same token, same resources, same validation, same write log.

## Endpoint

`POST /api/content/_mcp`, Streamable HTTP transport (JSON answers, no streaming, no session), protocol versions 2025-06-18 and 2025-03-26.
Authentication: `Authorization: Bearer <CONTENT_API_TOKEN>`. Set the env vars `CONTENT_API_TOKEN` (random, 32+ characters, e.g. `openssl rand -hex 32`) and `CONTENT_API_USER` (the admin username the agent acts as, recorded as author of each change). Either one empty = every call answers 401. The token reads personal and financial data: keep it like the admin password.

## Tools

| Tool | Data API call | Writes |
|---|---|---|
| `list_resources` | `GET /api/content` (resources, fields, types) | no |
| `list_items` {resource, limit, offset} | `GET /api/content/{resource}` | no |
| `get_item` {resource, id} | `GET /api/content/{resource}/{id}` | no |
| `create_item` {resource, data} | `POST /api/content/{resource}` | yes |
| `update_item` {resource, id, data} | `PATCH /api/content/{resource}/{id}` | yes |
| `site_health` | `GET /health` | no |

Nothing can be deleted (hide with `disabled`, unpublish with `publishedAt: null`). The server's instructions tell the agent to show a change before writing it.

## Connect a client

Claude Code:

```bash
claude mcp add --transport http ajroud-suite https://your-site.example/api/content/_mcp --header "Authorization: Bearer $CONTENT_API_TOKEN"
```

Claude Desktop / other clients (`mcpServers` JSON):

```json
{
  "mcpServers": {
    "ajroud-suite": {
      "type": "http",
      "url": "https://your-site.example/api/content/_mcp",
      "headers": { "Authorization": "Bearer <CONTENT_API_TOKEN>" }
    }
  }
}
```

## How it works

`Controller/McpController` handles JSON-RPC (`initialize`, `ping`, `tools/list`, `tools/call`, notifications answered 202). `McpTools` turns each tool call into a sub-request to the data API, so the API's rules apply unchanged. The route sits under the `content_api` firewall of `config/packages/security.yaml` (pattern `^/api/content`), which the core already has.

Tests: `modules/mcp/tests/McpTest.php`.
