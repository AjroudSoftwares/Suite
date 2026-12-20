<?php

declare(strict_types=1);

namespace App\Entity;

use App\Entity\traits\UserTraitEntity;
use App\Repository\ServiceRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Gedmo\Mapping\Annotation as Gedmo;
use Gedmo\Timestampable\Traits\TimestampableEntity;
use Gedmo\Translatable\Translatable;

#[ORM\Entity(repositoryClass: ServiceRepository::class)]
class Service implements Translatable, PublicContent
{
    use TimestampableEntity;
    use UserTraitEntity;
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;
    #[Gedmo\Translatable]
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $title = null;
    #[Gedmo\Translatable]
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;
    /** @var list<string>|null */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $images = null;
    /**
     * @var Collection<int, AbstractProspect>
     */
    // Inverse side: the join table is defined on the owning side (AbstractProspect::$services).
    #[ORM\ManyToMany(targetEntity: AbstractProspect::class, mappedBy: 'services')]
    private Collection $prospects;
    /**
     * @var Collection<int, Meeting>
     */
    #[ORM\OneToMany(mappedBy: 'service', targetEntity: Meeting::class)]
    private Collection $meetings;
    #[ORM\Column(nullable: true)]
    private ?bool $disabled = false;
    #[Gedmo\Locale]
    private ?string $locale = null;
    public function __construct()
    {
        $this->prospects = new ArrayCollection();
        $this->meetings = new ArrayCollection();
    }

    public function __toString(): string
    {
        return $this->getTitle() ?? ' ';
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

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;
        return $this;
    }

    public function getImages(): ?string
    {
        $images = $this->images;
        if (is_array($images)) {
            $images = implode(';', $images);
        }
        return $images;
    }

    public function getFirstImage(): ?string
    {
        return $this->images[0] ?? null;
    }

    /** @param list<string>|string|null $images a list, or paths separated by ';' (older rows) */
    public function setImages(array|string|null $images): static
    {
        if (is_string($images)) {
            $images = explode(';', $images);
        }
        $this->images = $images;
        return $this;
    }

    /**
     * @return Collection<int, AbstractProspect>
     */
    public function getProspects(): Collection
    {
        return $this->prospects;
    }

    public function addProspect(AbstractProspect $prospect): static
    {
        if (!$this->prospects->contains($prospect)) {
            $this->prospects->add($prospect);
            $prospect->addService($this);
        }

        return $this;
    }

    public function removeProspect(AbstractProspect $prospect): static
    {
        if ($this->prospects->removeElement($prospect)) {
            $prospect->removeService($this);
        }

        return $this;
    }

    /**
     * @return Collection<int, Meeting>
     */
    public function getMeetings(): Collection
    {
        return $this->meetings;
    }

    public function addMeeting(Meeting $meeting): static
    {
        if (!$this->meetings->contains($meeting)) {
            $this->meetings->add($meeting);
            $meeting->setService($this);
        }

        return $this;
    }

    public function removeMeeting(Meeting $meeting): static
    {
        if ($this->meetings->removeElement($meeting)) {
            // set the owning side to null (unless already changed)
            if ($meeting->getService() === $this) {
                $meeting->setService(null);
            }
        }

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

    public function setTranslatableLocale(?string $locale): void
    {
        $this->locale = $locale;
    }
}
