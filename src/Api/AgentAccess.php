<?php

declare(strict_types=1);

namespace App\Api;

/**
 * AI agents connected with OAuth (Claude's connectors, any MCP client), provided by the Enterprise module mcp. The
 * data API accepts their bearer tokens besides CONTENT_API_TOKEN, and limits them to the resources an admin opened.
 * Without the module, only CONTENT_API_TOKEN works and nothing is limited.
 */
interface AgentAccess
{
    /** Security token attribute holding the agent's grant id; absent for CONTENT_API_TOKEN. */
    public const string TOKEN_ATTRIBUTE = 'agent_grant';

    /**
     * The admin an agent's access token acts as, and its grant id; null when the token is not a valid agent token.
     *
     * @return array{user: string, grant: string}|null
     */
    public function authenticate(string $token): ?array;

    /** Whether the agent of this grant may read, or with $write change, a data API resource. */
    public function allows(string $grant, string $resource, bool $write): bool;

    /** Absolute URL of the OAuth protected resource metadata (RFC 9728), announced in 401 answers. */
    public function resourceMetadataUrl(): string;
}
