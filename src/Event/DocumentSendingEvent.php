<?php

declare(strict_types=1);

namespace App\Event;

use App\Entity\AbstractQuote;

/**
 * Asked before a quote or an invoice is emailed to its client (DocumentSender): a listener refuses it with the reason
 * shown to the admin, e.g. the mcp module while an AI-made document awaits review. Nothing refuses in Community.
 */
final class DocumentSendingEvent
{
    /** @var array{string, array<string, string>}|null */
    private ?array $refusal = null;

    public function __construct(public readonly AbstractQuote $document)
    {
    }

    /** @param array<string, string> $parameters translation key (messages domain) and its parameters */
    public function refuse(string $messageKey, array $parameters = []): void
    {
        $this->refusal ??= [$messageKey, $parameters];
    }

    /** @return array{string, array<string, string>}|null the first refusal */
    public function refusal(): ?array
    {
        return $this->refusal;
    }
}
