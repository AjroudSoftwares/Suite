<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Mcp;

use AjroudSoftwares\AdminBundle\Mcp\Entity\AgentGrant;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/** The AI app making the current request, and the person it acts as. */
final readonly class CurrentAgent
{
    public function __construct(private TokenStorageInterface $tokens, private EntityManagerInterface $manager)
    {
    }

    /** Id of its connection; null when the request does not come from a connected app. */
    public function grantId(): ?string
    {
        $token = $this->tokens->getToken();
        $grant = $token?->hasAttribute(AgentTokens::TOKEN_ATTRIBUTE) === true ? $token->getAttribute(AgentTokens::TOKEN_ATTRIBUTE) : null;

        return \is_string($grant) ? $grant : null;
    }

    public function app(): string
    {
        $id = $this->grantId();

        return ($id !== null ? $this->manager->find(AgentGrant::class, (int) $id)?->getClient()->getName() : null) ?? 'API token';
    }

    public function username(): string
    {
        return $this->tokens->getToken()?->getUserIdentifier() ?? '';
    }
}
