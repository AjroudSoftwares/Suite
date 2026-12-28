<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Change\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A change to something public by an AI app, or by someone who may not publish, held until a person who may saves it
 * from the admin's form.
 *
 * @internal
 */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'admin_change')]
class HeldChange
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    protected ?int $id = null; // set by Doctrine

    #[ORM\Column(name: 'created_at')]
    public readonly \DateTimeImmutable $createdAt;

    /** @param array<string, mixed> $values as the admin's form receives them */
    public function __construct(
        #[ORM\Column(length: 64)]
        public readonly string $admin,
        /** Null for a new record. */
        #[ORM\Column(length: 64, nullable: true)]
        public readonly ?string $record,
        /** The AI app; null when a person made it in the admin. */
        #[ORM\Column(length: 200, nullable: true)]
        public readonly ?string $app,
        #[ORM\Column(length: 180)]
        public readonly string $username,
        #[ORM\Column(name: 'form_values', type: Types::JSON)]
        public readonly array $values,
    ) {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }
}
