<?php

declare(strict_types=1);

namespace App\Entity;

use AjroudSoftwares\AdminBundle\Moderation\Moderated;
use AjroudSoftwares\AdminBundle\Moderation\ModerationStatus;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

// What a visitor writes under a guide. It is not public until somebody approves it.
#[ORM\Entity]
class GuideComment implements \Stringable, Moderated
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column(enumType: ModerationStatus::class)]
    private ModerationStatus $status = ModerationStatus::Pending;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Guide $guide,
        #[ORM\Column(length: 100)]
        private string $author,
        #[ORM\Column(type: Types::TEXT)]
        private string $text,
    ) {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function __toString(): string
    {
        return $this->author;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getGuide(): Guide
    {
        return $this->guide;
    }

    public function getAuthor(): string
    {
        return $this->author;
    }

    public function getText(): string
    {
        return $this->text;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getStatus(): ModerationStatus
    {
        return $this->status;
    }

    public function getModerationStatus(): ModerationStatus
    {
        return $this->status;
    }

    public function moderate(ModerationStatus $status): void
    {
        $this->status = $status;
    }
}
