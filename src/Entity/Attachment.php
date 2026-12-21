<?php

declare(strict_types=1);

namespace App\Entity;

use App\Entity\traits\UserTraitEntity;
use Doctrine\ORM\Mapping as ORM;
use Gedmo\Timestampable\Traits\TimestampableEntity;

/**
 * A private file kept with a record: contract, delivery note, supplier's PDF (App\Service\Attachments). The record is
 * named like in the data API (ContentResources: invoice, client…) and not by a relation, so any entity can have files,
 * those of modules included; AttachmentCleanupListener deletes them with their record.
 */
#[ORM\Entity]
#[ORM\Table(name: 'attachment')]
#[ORM\Index(name: 'attachment_record', columns: ['record_type', 'record_id'])]
class Attachment implements \Stringable
{
    use TimestampableEntity;
    use UserTraitEntity;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\Column(length: 50)]
        private string $recordType,
        #[ORM\Column(length: 36)]
        private string $recordId,
        /** The name it was uploaded with. */
        #[ORM\Column(length: 255)]
        private string $name,
        /** Key in Storages::files(), never shown. */
        #[ORM\Column(length: 255, unique: true)]
        private string $path,
        #[ORM\Column(length: 100)]
        private string $mimeType,
        /** Bytes. */
        #[ORM\Column]
        private int $size,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getRecordType(): string
    {
        return $this->recordType;
    }

    public function getRecordId(): string
    {
        return $this->recordId;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getPath(): string
    {
        return $this->path;
    }

    public function getMimeType(): string
    {
        return $this->mimeType;
    }

    public function getSize(): int
    {
        return $this->size;
    }

    public function __toString(): string
    {
        return $this->name;
    }
}
