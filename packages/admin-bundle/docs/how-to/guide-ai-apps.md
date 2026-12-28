---
title: Guide AI apps with texts and prompts
summary: Give connected AI apps your style guide or glossary to read (MCP resources), and people ready-made requests to pick (MCP prompts), limited to who may use them.
applies_to: 0.7
related: [how-to/connect-ai-apps.md, reference/php-api.md]
---

# Guide AI apps with texts and prompts

**Result:** an AI app reads how you write before it writes, and people start a task with one click instead of explaining it each time. Needs the [MCP module](connect-ai-apps.md).

<!-- example: src/Mcp/EditorialGuide.php -->
```php
<?php

declare(strict_types=1);

namespace App\Mcp;

use AjroudSoftwares\AdminBundle\Mcp\Prompt;
use AjroudSoftwares\AdminBundle\Mcp\PromptProvider;
use AjroudSoftwares\AdminBundle\Mcp\Resource;
use AjroudSoftwares\AdminBundle\Mcp\ResourceProvider;

// A service implementing these interfaces is found by autoconfiguration: nothing to register.
final readonly class EditorialGuide implements PromptProvider, ResourceProvider
{
    private const string STYLE = <<<'MARKDOWN'
        # How we write
        - Short sentences, no jargon.
        - Every fact has a source.
        MARKDOWN;

    // What an AI app can read before it writes.
    public function resources(): iterable
    {
        yield new Resource(
            uri: 'guide://style',
            name: 'Style guide',
            description: 'How our articles are written. Read it before writing or correcting one.',
            text: static fn (): string => self::STYLE,
            role: 'ADMIN_ARTICLE_EDIT', // the user must be allowed to change articles…
            subject: 'article',         // …and a person must have opened them to AI apps
        );
    }

    // What a person can pick in the app instead of typing it.
    public function prompts(): iterable
    {
        yield new Prompt(
            name: 'draft_article',
            title: 'Draft an article',
            description: 'Writes a first version in our style and saves it as a draft.',
            text: static fn (array $arguments): string => \sprintf("Read guide://style. Then draft an article about \"%s\", show it to me, and save it once I agree.\n\n%s", $arguments['subject'], self::STYLE),
            arguments: [['name' => 'subject', 'description' => 'What it is about', 'required' => true]],
            role: 'ADMIN_ARTICLE_EDIT',
            subject: 'article',
        );
    }
}
```

- **Resources** are texts the app can read. The text is computed when it is read, so it can come from your database or a file. Give the address a scheme of your own.
- **Prompts** appear in the app's menu. The arguments are typed by the person; their text goes to the AI as it is.
- `role` and `subject` work as for a [tool](connect-ai-apps.md#5-add-your-own-tools): what the user or the permission table does not allow is not listed and cannot be read. Without them, every connected app sees it.
- A resource is what your code returns: apply the limits of the admin's `query()` yourself, and keep secrets out.

Many apps read a resource only when the person picks it. For what the AI must always know, use `mcp.instructions`, or repeat it in the prompt as above.
