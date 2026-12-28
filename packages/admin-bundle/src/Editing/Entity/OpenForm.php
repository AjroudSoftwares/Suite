<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Editing\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * An edit form somebody has open, and what they typed in it and did not save. Written by OpenForms, straight to the
 * database.
 *
 * @internal
 */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'admin_open_form')]
#[ORM\UniqueConstraint(name: 'admin_open_form_record', columns: ['admin', 'record', 'username'])]
#[ORM\Index(name: 'admin_open_form_seen', columns: ['seen_at'])]
class OpenForm
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    protected ?int $id = null; // set by Doctrine

    /** @param array<string, mixed>|null $values by input; null when nothing is unsaved */
    public function __construct(
        #[ORM\Column(length: 64)]
        public readonly string $admin,
        /** Empty for a record that is being created. */
        #[ORM\Column(length: 64)]
        public readonly string $record,
        #[ORM\Column(length: 180)]
        public readonly string $username,
        #[ORM\Column(name: 'seen_at')]
        public readonly \DateTimeImmutable $seenAt,
        #[ORM\Column(name: 'saved_at', nullable: true)]
        public readonly ?\DateTimeImmutable $savedAt,
        #[ORM\Column(name: 'form_values', type: Types::JSON, nullable: true)]
        public readonly ?array $values,
        /** FormVersion of the record the values were typed on. */
        #[ORM\Column(name: 'form_version', type: Types::TEXT, nullable: true)]
        public readonly ?string $version,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }
}
