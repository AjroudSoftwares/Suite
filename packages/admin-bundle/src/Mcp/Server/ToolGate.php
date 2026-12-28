<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Mcp\Server;

use AjroudSoftwares\AdminBundle\Mcp\AccessLevel;
use AjroudSoftwares\AdminBundle\Mcp\AgentPermissions;
use AjroudSoftwares\AdminBundle\Mcp\CurrentAgent;
use AjroudSoftwares\AdminBundle\Mcp\Tool;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * What the current app may do: what a person opened to AI apps, and never more than its user may do in the admin.
 * Decided from the database and the user's roles only; nothing written in a record can change it.
 *
 * @internal
 */
final readonly class ToolGate
{
    public function __construct(private CurrentAgent $agent, private AgentPermissions $permissions, private AuthorizationCheckerInterface $authorization)
    {
    }

    public function opens(Tool $tool): bool
    {
        return $this->allows($tool->role, $tool->subject, $tool->level);
    }

    /** @param string|null $role role or security attribute the user must have */
    public function allows(?string $role, ?string $subject, AccessLevel $level = AccessLevel::Read): bool
    {
        return ($subject === null || $this->level($subject)->includes($level)) && ($role === null || $this->authorization->isGranted($role));
    }

    /** The table limits connected apps; a request without a connection (ajroud_admin.mcp.oauth_only: false) is only limited by its user's rights. */
    public function level(string $subject): AccessLevel
    {
        return $this->agent->grantId() === null ? AccessLevel::Write : $this->permissions->level($subject);
    }
}
