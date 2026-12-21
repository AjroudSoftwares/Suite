<?php

declare(strict_types=1);

namespace App\Entity;

use App\Entity\traits\UserTraitEntity;
use Doctrine\ORM\Mapping as ORM;
use Gedmo\Timestampable\Traits\TimestampableEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A dated note on a record: a call's summary, what the client asked, a reminder for the team (App\Service\Notes).
 * The record is named like in the data API (ContentResources: client, deal, invoice…), like attachments, so any
 * entity can have notes, those of modules included; NoteCleanupListener deletes them with their record.
 */
#[ORM\Entity]
#[ORM\Table(name: 'note')]
#[ORM\Index(name: 'note_record', columns: ['record_type', 'record_id'])]
class Note implements \Stringable
{
    use TimestampableEntity;
    use UserTraitEntity;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 50)]
    #[Assert\NotBlank]
    private string $recordType = '';

    #[ORM\Column(length: 36)]
    #[Assert\NotBlank]
    private string $recordId = '';

    #[ORM\Column(type: 'text')]
    #[Assert\NotBlank]
    #[Assert\Length(max: 10000)]
    private string $text = '';

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getRecordType(): string
    {
        return $this->recordType;
    }

    public function setRecordType(string $recordType): static
    {
        $this->recordType = $recordType;

        return $this;
    }

    public function getRecordId(): string
    {
        return $this->recordId;
    }

    public function setRecordId(string $recordId): static
    {
        $this->recordId = $recordId;

        return $this;
    }

    public function getText(): string
    {
        return $this->text;
    }

    public function setText(?string $text): static
    {
        $this->text = trim((string) $text);

        return $this;
    }

    public function __toString(): string
    {
        $line = strtok($this->text, "\n");

        return mb_strimwidth($line === false ? '' : $line, 0, 80, '…');
    }
}
