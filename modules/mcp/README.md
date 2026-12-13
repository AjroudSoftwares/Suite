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

## Connect an AI app with OAuth (Claude connectors)

The install is its own OAuth 2.1 authorization server, so an app connects with the MCP address alone, no token to copy:

1. Paramètres → **AI agents** (`/admin/settings/agents`): choose what agents may do with each resource (*No access*, *Read*, *Read and change*; default: no access). It applies at once to every connected app. Read-only resources (admin accounts, signatures) never go above *Read*.
2. In Claude (web, desktop, mobile): Settings → Connectors → Add custom connector, paste `https://your-site.example/api/content/_mcp`. Claude Code: `claude mcp add --transport http suite https://your-site.example/api/content/_mcp`.
3. The app opens the site's consent page (`/oauth/authorize`): log in as an admin, check the app name and where it sends you back, *Approve*.
4. The agent then acts as that admin (author of its changes), within the permissions. Revoke a connection on the same settings page.

How it works, for reviewers:

| Step | Endpoint | Notes |
|---|---|---|
| Discovery | 401 from `/api/content/*` with `WWW-Authenticate: Bearer resource_metadata=…`; `/.well-known/oauth-protected-resource/api/content/_mcp` (RFC 9728); `/.well-known/oauth-authorization-server` (RFC 8414) | `OAuthMetadataController` |
| Registration | `POST /oauth/register` (RFC 7591) | Open, grants nothing. Redirect URIs: https, or http on localhost. Clients nobody approved within a day are deleted |
| Consent | `GET/POST /oauth/authorize` | `ROLE_ADMIN`, CSRF, exact redirect URI match, PKCE S256 required, code valid 5 minutes, once |
| Tokens | `POST /oauth/token` | `authorization_code` and `refresh_token`. Access token 1 hour, refresh token 30 days, both replaced at each refresh. Only SHA-256 hashes are stored (`mcp_grant`) |
| Revocation | `POST /oauth/revoke` (RFC 7009), or *Revoke* in the admin | |

The core only knows the interface `App\Api\AgentAccess` (`AgentTokens` implements it): `ContentApiAuthenticator` accepts the agents' tokens besides `CONTENT_API_TOKEN` and `ContentApiController` checks the permissions, so the REST API and the MCP tools apply the same limits. `CONTENT_API_TOKEN` itself is not limited by the permissions (scripts, the owner's Claude Code). Tables `mcp_client`, `mcp_grant`, `mcp_permission`: migration `Version20261213120000` (Paramètres → Migrations); before it runs, agents simply cannot connect.

## Connect a client with the token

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

Tests: `modules/mcp/tests/McpTest.php`, `modules/mcp/tests/AgentOAuthTest.php` (the whole OAuth flow).
