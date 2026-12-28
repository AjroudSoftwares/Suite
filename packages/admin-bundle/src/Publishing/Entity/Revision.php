<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Publishing\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A record as it was after a change. Written by RevisionStore, straight to the database.
 *
 * @internal
 */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'admin_revision')]
#[ORM\Index(name: 'admin_revision_record', columns: ['admin', 'record', 'id'])]
class Revision
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    protected ?int $id = null; // set by Doctrine

    #[ORM\Column(name: 'created_at')]
    public readonly \DateTimeImmutable $createdAt;

    /**
     * @param list<string>         $changed  inputs that differ from the revision before
     * @param array<string, mixed> $snapshot values by input (Snapshots)
     */
    public function __construct(
        #[ORM\Column(length: 64)]
        public readonly string $admin,
        #[ORM\Column(length: 64)]
        public readonly string $record,
        /** One of the RevisionRecorder constants. */
        #[ORM\Column(length: 16)]
        public readonly string $event,
        /** Null when nobody was logged in (a command), or when the change was made outside the admin. */
        #[ORM\Column(length: 180, nullable: true)]
        public readonly ?string $username,
        /** The AI app that made or proposed the change. */
        #[ORM\Column(length: 200, nullable: true)]
        public readonly ?string $app,
        #[ORM\Column(length: 255, nullable: true)]
        public readonly ?string $note,
        #[ORM\Column(type: Types::JSON)]
        public readonly array $changed,
        #[ORM\Column(type: Types::JSON)]
        public readonly array $snapshot,
        /** Stored files the snapshot needs: "|path|path|". */
        #[ORM\Column(type: Types::TEXT, nullable: true)]
        public readonly ?string $files,
    ) {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }
}
