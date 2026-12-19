<?php

declare(strict_types=1);

namespace App\Event;

/**
 * A record was created or changed through the data API (ContentApiController, also every MCP tool), after it was
 * saved. The mcp module records changes made by AI agents for review; a listener may add a note to the API answer.
 */
final class ContentWrittenEvent
{
    private ?string $note = null;

    /**
     * @param array<string, array{mixed, mixed}> $changes field => [value before (null on creation), value after], as
     *                                                    the API shows them (ids for references)
     * @param string|null                        $agentGrant the AI agent's connection (AgentAccess), null for the static token
     */
    public function __construct(
        public readonly string $resource,
        public readonly string $id,
        public readonly bool $created,
        public readonly array $changes,
        public readonly ?string $agentGrant,
    ) {
    }

    /** Shown to the API client as "note" in the answer (e.g. "awaiting review"). */
    public function setNote(string $note): void
    {
        $this->note = $note;
    }

    public function note(): ?string
    {
        return $this->note;
    }
}
