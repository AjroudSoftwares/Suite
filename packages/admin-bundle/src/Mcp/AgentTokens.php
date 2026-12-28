<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Mcp;

use AjroudSoftwares\AdminBundle\Mcp\Entity\AgentGrant;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Checks the access tokens of connected AI apps. McpAuthenticator uses it; use it in your own authenticator to accept
 * them on another firewall, and keep the grant's id as the TOKEN_ATTRIBUTE of the security token.
 */
final readonly class AgentTokens
{
    /** Attribute of the security token holding the id of the connection (AgentGrant). */
    public const string TOKEN_ATTRIBUTE = 'agent_grant';

    public function __construct(private EntityManagerInterface $manager, private McpUrls $urls)
    {
    }

    /** The connection of a valid token, or null: unknown, expired, revoked, or issued for another server. */
    public function authenticate(string $token): ?AgentGrant
    {
        $grant = $token !== '' ? Migrated::orUnavailable(fn (): ?AgentGrant => $this->manager->getRepository(AgentGrant::class)->findOneBy(['accessHash' => AgentGrant::hash($token)])) : null;
        if ($grant === null || !$grant->acceptsAccessToken() || ($grant->getResource() !== null && !$this->urls->isEndpoint($grant->getResource()))) {
            return null;
        }
        if ($grant->getLastUsedAt() < new \DateTimeImmutable('-5 minutes')) {
            $grant->touch();
            $this->manager->flush();
        }

        return $grant;
    }

    /** Value of the WWW-Authenticate header of a 401: it tells the app where to log in. */
    public function challenge(bool $invalidToken): string
    {
        return \sprintf('Bearer resource_metadata="%s", scope="mcp"%s', $this->urls->resourceMetadata(), $invalidToken ? ', error="invalid_token"' : '');
    }
}
