<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Mcp\Entity;

use AjroudSoftwares\AdminBundle\Mcp\AccessLevel;
use Doctrine\ORM\Mapping as ORM;

/**
 * The level a person chose for one subject. A subject without a row is closed.
 *
 * @internal
 */
#[ORM\Entity]
#[ORM\Table(name: 'mcp_permission')]
class AgentPermission
{
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'resource', length: 64)]
        private string $subject,
        #[ORM\Column(name: 'access', length: 10)]
        private string|AccessLevel $level,
    ) {
        $this->setLevel(\is_string($level) ? AccessLevel::from($level) : $level);
    }

    public function getSubject(): string
    {
        return $this->subject;
    }

    public function getLevel(): AccessLevel
    {
        return $this->level instanceof AccessLevel ? $this->level : AccessLevel::tryFrom($this->level) ?? AccessLevel::None;
    }

    public function setLevel(AccessLevel $level): void
    {
        $this->level = $level->value;
    }
}
