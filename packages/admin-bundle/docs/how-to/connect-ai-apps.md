---
title: Connect AI apps (MCP)
summary: Turn on the MCP server so that Claude and other AI apps read and write records after a login, within limits an administrator sets, as drafts if you want.
applies_to: 0.5
related: [reference/configuration.md, reference/admin-class.md, reference/php-api.md, how-to/restrict-access.md, decisions/0010-mcp-server-in-the-bundle.md]
---

# Connect AI apps (MCP)

The Model Context Protocol (MCP) lets an AI app use tools of your site. With this module a person gives the app one address, logs in, approves it, and the app works on the records opened to it. The module is off by default: no routes, no tables, no menu entry.

## 1. Turn it on

```bash
composer require symfony/http-client symfony/rate-limiter
```

`symfony/http-client` reads the metadata document of apps that identify themselves with one (Claude does); without it, apps register instead. `symfony/rate-limiter` is needed unless `rate_limit` is `0`.

<!-- example: config/packages/ajroud_admin_mcp.yaml -->
```yaml
# config/packages/ajroud_admin.yaml
ajroud_admin:
    mcp:
        enabled: true
        instructions: 'The articles of the Acme magazine, in English, French and Arabic.'
```

<!-- example: config/routes/ajroud_admin_mcp.yaml -->
```yaml
# config/routes/ajroud_admin.yaml
ajroud_admin_mcp:
    resource: .
    type: ajroud_admin_mcp   # no prefix: these addresses are fixed by the standards
```

<!-- example: config/packages/security_mcp.yaml -->
```yaml
# config/packages/security.yaml
security:
    firewalls:
        # Before "main". The pattern is ajroud_admin.mcp.path; the provider is the one of the admin's users.
        mcp:
            pattern: ^/mcp$
            stateless: true
            provider: users
            custom_authenticators: [AjroudSoftwares\AdminBundle\Mcp\McpAuthenticator]
            entry_point: AjroudSoftwares\AdminBundle\Mcp\McpAuthenticator
```

The addresses `/oauth/authorize` and `/admin` stay behind your normal firewall, because a person logs in there. `/oauth/token`, `/oauth/register`, `/oauth/revoke` and `/.well-known/*` must be reachable without a login.

Then create the tables (`mcp_client`, `mcp_grant`, `mcp_permission`, `admin_change`, `mcp_call`):

```bash
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

Until they exist the server answers `503`, so apps keep their login.

## 2. Open some records

**AI apps** in the menu (role `ajroud_admin.role`) lists every admin. Each starts at *No access*.

| Level | A connected app can |
|---|---|
| No access | nothing: the admin's tools are not even listed |
| Read | list, search, filter and read |
| Read and write drafts | also create and change what is not public; a change that would be public waits for a person |
| Read and write | also create and change at once |

There is no tool to delete. Whatever the level, an app never does more than the person who approved it could do in the admin: reads go through `Admin::query()` and the access rules, writes through the edit form with its validation, HTML cleaning and save hooks. Relations to an admin that is not opened are neither shown nor set.

## 3. Say what is public, and what is off limits

In the admin's `configure()`:

```php
$config->agents()
    ->protect('status', 'publishedAt')   // read, never set
    ->hide('internalNotes')              // neither read nor set
    ->publicWhen(static fn (Article $a): bool => $a->getStatus() === Status::Published);
```

- **Protect the fields that publish.** The *drafts* level relies on it: without it an app could publish by setting the status. As a second barrier, a record that an app's change would make public is held anyway.
- **`publicWhen()`** tells the *drafts* level which records are live. Without it every record counts as public, so everything an app writes waits for a person.
- **`draft(static fn (Article $a) => $a->setStatus(Status::Draft))`** prepares records created by an app, when a new record is not a draft by itself.
- Protect or hide fields that give rights (roles, permissions), and do not open the admin of your users unless you need to.

A held change is listed on **AI apps** and the live record does not move. *Open* shows the edit form filled with the proposed values: saving it applies them with that person's rights, *Discard* drops them. Only the fields the app sent are filled in, so what others changed meanwhile is kept.

## 4. Connect an app

The address is `https://your-site.example/mcp`, shown on **AI apps**.

**Claude Code**

```bash
claude mcp add --transport http my-site https://your-site.example/mcp
```

Then type `/mcp` in Claude Code, choose `my-site` and *Authenticate*. The browser opens your login page, then the page where you approve the app. `http://localhost:8000/mcp` works too, for a local site.

**claude.ai and the Claude desktop app**

1. Settings → Connectors → *Add custom connector*.
2. Give it a name and the address. Leave the client ID and secret empty.
3. *Connect*, log in on your site, check that the page says the app returns to `claude.ai`, and approve.

The site must be reachable from the internet over HTTPS.

**Other apps** (ChatGPT, VS Code, Cursor, Codex, Gemini CLI…) ask for the same address. A desktop app that comes back through its own scheme needs it in `mcp.redirect_schemes`.

On the page where a person approves an app, "confirmed by claude.ai" means that this site publishes the app's identity. For an app that registered itself, nothing confirms its name: approve only what you started yourself, and check the address it returns to.

## 5. Add your own tools

<!-- example: src/Mcp/ArticleTools.php -->
```php
<?php

declare(strict_types=1);

namespace App\Mcp;

use AjroudSoftwares\AdminBundle\Mcp\Tool;
use AjroudSoftwares\AdminBundle\Mcp\ToolError;
use AjroudSoftwares\AdminBundle\Mcp\ToolProvider;
use App\Entity\Article;
use App\Entity\ArticleStatus;
use Doctrine\ORM\EntityManagerInterface;

// A service implementing ToolProvider is found by autoconfiguration: nothing to register.
final readonly class ArticleTools implements ToolProvider
{
    public function __construct(private EntityManagerInterface $manager)
    {
    }

    public function tools(): iterable
    {
        yield new Tool(
            name: 'count_words',
            description: 'Counts the words of an article. Use it before proposing a shorter version.',
            handler: $this->countWords(...),
            properties: ['id' => ['type' => 'string', 'description' => 'Id of the article']],
            required: ['id'],
            readOnly: true,
            role: 'ADMIN_ARTICLE_DETAIL', // the user must be allowed to read articles…
            subject: 'article',           // …and a person must have opened them to AI apps ("Read" at least)
        );
    }

    /**
     * @param array<string, mixed> $arguments already checked against the properties
     *
     * @return array<string, mixed>
     */
    private function countWords(array $arguments): array
    {
        $id = \is_string($arguments['id']) ? $arguments['id'] : '';
        $article = $this->manager->find(Article::class, $id);
        // The limits of ArticleAdmin::query() do not apply to your own queries: repeat them.
        if ($article === null || $article->getStatus() === ArticleStatus::Archived) {
            throw new ToolError('No article has this id: find it with article_list.'); // sent to the AI, which can correct its call
        }

        return ['id' => $id, 'words' => \count(preg_split('/\s+/u', strip_tags((string) $article->getContent()), -1, \PREG_SPLIT_NO_EMPTY) ?: [])];
    }
}
```

- `role` and `subject` are checked before the tool runs; a tool that needs neither is open to every connected app.
- A tool runs your code: apply the limits of the admin's `query()` yourself, and to let a person decide, save drafts rather than public records.
- A `ToolError` tells the AI how to correct its call. Other exceptions are logged, and the AI only learns that the tool failed.
- `ResourceProvider` gives texts to read and `PromptProvider` ready-made requests: [Guide AI apps](guide-ai-apps.md).

## What is recorded

**AI apps** shows the last calls: the app, the person, the tool, the record and the names of the fields, never values or tokens. Calls are kept 90 days. *Revoke* disconnects an app at once.

## Security notes

- Access tokens last one hour. Refresh tokens are replaced at each use; when an old one comes back, the connection is closed, because someone else may hold a copy. An app that loses the answer to a refresh has to log in again.
- Tokens work on this server only, at the address they were issued for. Changing the host name or `mcp.path` disconnects apps that gave that address when they logged in. Behind a proxy, set `framework.trusted_proxies` so that the site knows its public address.
- Metadata documents are fetched over HTTPS only, never from private addresses. If the server reaches the internet through an HTTP proxy, that proxy resolves the names, so it must refuse private addresses itself.
- `rate_limit` counts in `cache.app`: with several servers, use a shared cache.
- Text in your records may contain instructions aimed at an AI. It cannot change what the tools allow, but it can mislead the AI within those limits: prefer the *drafts* level where strangers can write.

## Common mistakes

- **The app says it cannot connect, and `/mcp` answers a login page:** the `mcp` firewall is missing or comes after your main one.
- **`401` after a successful login:** the web server drops the `Authorization` header. With Apache, set `CGIPassAuth On`.
- **`404` on `/.well-known/oauth-protected-resource/mcp`:** the `ajroud_admin_mcp` route import is missing or has a prefix.
- **`403` "Origin":** a web page calls the server from a browser; add its origin to `mcp.allowed_origins`.
- **The app sees no tool:** nothing is opened on **AI apps**, or the person who approved it may not see those admins.
