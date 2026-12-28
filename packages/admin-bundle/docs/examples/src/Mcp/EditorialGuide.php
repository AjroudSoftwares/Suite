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
