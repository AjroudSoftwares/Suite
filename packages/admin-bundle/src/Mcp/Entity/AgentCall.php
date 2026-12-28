<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Mcp\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * One tool call of a connected app: who, what, which fields. Never a value nor a token.
 *
 * @internal
 */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'mcp_call')]
#[ORM\Index(name: 'mcp_call_date', columns: ['created_at'])]
class AgentCall
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    protected ?int $id = null; // set by Doctrine

    /** @param list<string> $fields */
    public function __construct(
        #[ORM\Column(name: 'created_at')]
        public readonly \DateTimeImmutable $createdAt,
        #[ORM\Column(length: 200)]
        public readonly string $app,
        #[ORM\Column(length: 180)]
        public readonly string $username,
        #[ORM\Column(length: 128)]
        public readonly string $tool,
        #[ORM\Column(length: 64, nullable: true)]
        public readonly ?string $subject,
        #[ORM\Column(length: 64, nullable: true)]
        public readonly ?string $record,
        #[ORM\Column(type: Types::JSON)]
        public readonly array $fields,
        #[ORM\Column]
        public readonly bool $failed,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }
}
