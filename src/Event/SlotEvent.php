<?php

declare(strict_types=1);

namespace App\Event;

/**
 * Dispatched by {{ suite_slot('name') }} in the public templates: a module adds markup at that place without changing
 * them (docs/11-ai-and-launch-plan.md §3 A, modules/README.md). A listener checks $event->name and calls add().
 *
 * Public pages are cached for everyone: a listener must not depend on the visitor (no session, no app.user, no
 * cookie), only on the page (route, locale, context).
 *
 * Slots: head (in <head>), nav.links (<a> elements in the top menu), footer.company and footer.legal (<li> elements),
 * home.after_services, service.after_content (context: service), contact.after_form.
 */
final class SlotEvent
{
    /** @var list<array{string, array<string, mixed>}|string> templates to render, or ready HTML */
    private array $parts = [];

    /** @param array<string, mixed> $context what the template passed (e.g. the service) */
    public function __construct(
        public readonly string $name,
        public readonly array $context = [],
    ) {
    }

    /** @param array<string, mixed> $parameters */
    public function addTemplate(string $template, array $parameters = []): void
    {
        $this->parts[] = [$template, $parameters];
    }

    /** Ready HTML: escaping is the listener's job. */
    public function addHtml(string $html): void
    {
        $this->parts[] = $html;
    }

    /** @return list<array{string, array<string, mixed>}|string> */
    public function parts(): array
    {
        return $this->parts;
    }
}
