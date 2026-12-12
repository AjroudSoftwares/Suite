<?php

namespace App\Entity;

use App\Repository\StickyFlashRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Gedmo\Mapping\Annotation as Gedmo;
use Gedmo\Translatable\Translatable;

#[ORM\Entity(repositoryClass: StickyFlashRepository::class)]
class StickyFlash implements Translatable
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $label = null;

    #[Gedmo\Translatable]
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $header = null;
    #[Gedmo\Translatable]
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $content = null;

    #[ORM\Column(nullable: true)]
    private ?bool $disabled = null;

    /**
     * @var Collection<int, Button>
     */
    #[ORM\OneToMany(mappedBy: 'stickyFlash', targetEntity: Button::class, orphanRemoval: true, cascade: ['persist', 'remove'])]
    private Collection $buttons;

    #[Gedmo\Locale]
    private ?string $locale = null;

    public function __construct()
    {
        $this->buttons = new ArrayCollection();
    }

    public function __toString(): string
    {
        return $this->getId() ? (string)$this->getId() : 'New';
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getLabel(): ?string
    {
        return $this->label;
    }

    public function setLabel(?string $label): static
    {
        $this->label = $label;

        return $this;
    }

    public function getHeader(): ?string
    {
        return $this->header;
    }

    public function setHeader(?string $header): static
    {
        $this->header = $header;

        return $this;
    }

    public function getContent(): ?string
    {
        return $this->content;
    }

    public function setContent(?string $content): static
    {
        $this->content = $content;

        return $this;
    }

    public function isDisabled(): ?bool
    {
        return $this->disabled;
    }

    public function setDisabled(?bool $disabled): static
    {
        $this->disabled = $disabled;

        return $this;
    }

    /**
     * @return Collection<int, Button>
     */
    public function getButtons(): Collection
    {
        return $this->buttons;
    }

    public function addButton(Button $button): static
    {
        if (!$this->buttons->contains($button)) {
            $this->buttons->add($button);
            $button->setStickyFlash($this);
        }

        return $this;
    }

    public function removeButton(Button $button): static
    {
        if ($this->buttons->removeElement($button)) {
            // set the owning side to null (unless already changed)
            if ($button->getStickyFlash() === $this) {
                $button->setStickyFlash(null);
            }
        }

        return $this;
    }

    public function setTranslatableLocale(?string $locale): void
    {
        $this->locale = $locale;
    }
}
