<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Gedmo\Mapping\Annotation as Gedmo;
use Gedmo\Translatable\Translatable;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
class Guide implements \Stringable, Translatable
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    #[Gedmo\Translatable]
    private ?string $title = null;

    // A draft may be saved without a text; the group "publish" is checked before the guide goes online.
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Assert\NotBlank(groups: ['publish'])]
    #[Gedmo\Translatable]
    private ?string $body = null;

    // Content blocks: a text column that holds their JSON.
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Gedmo\Translatable]
    private ?string $extras = null;

    #[ORM\Column(nullable: true)]
    private ?int $minutes = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $cover = null;

    // State of the main language; the bundle keeps those of the other languages.
    #[ORM\Column(enumType: GuideStatus::class)]
    private GuideStatus $status = GuideStatus::Draft;

    public function __toString(): string
    {
        return (string) $this->title;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function setTitle(?string $title): static
    {
        $this->title = $title;

        return $this;
    }

    public function getBody(): ?string
    {
        return $this->body;
    }

    public function setBody(?string $body): static
    {
        $this->body = $body;

        return $this;
    }

    public function getExtras(): ?string
    {
        return $this->extras;
    }

    public function setExtras(?string $extras): static
    {
        $this->extras = $extras;

        return $this;
    }

    public function getMinutes(): ?int
    {
        return $this->minutes;
    }

    public function setMinutes(?int $minutes): static
    {
        $this->minutes = $minutes;

        return $this;
    }

    public function getCover(): ?string
    {
        return $this->cover;
    }

    public function setCover(?string $cover): static
    {
        $this->cover = $cover;

        return $this;
    }

    public function getStatus(): GuideStatus
    {
        return $this->status;
    }

    public function setStatus(GuideStatus $status): static
    {
        $this->status = $status;

        return $this;
    }
}
