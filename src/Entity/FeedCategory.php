<?php

declare(strict_types=1);

namespace App\Entity;

use App\Entity\traits\UserTraitEntity;
use App\Repository\FeedCategoryRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Gedmo\Timestampable\Traits\TimestampableEntity;

#[ORM\Entity(repositoryClass: FeedCategoryRepository::class)]
class FeedCategory
{
    use TimestampableEntity;
    use UserTraitEntity;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $title = null;
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $description = null;
    /** @var Collection<int, FeedProvider> */
    #[ORM\ManyToMany(targetEntity: FeedProvider::class, mappedBy: 'categories')]
    private Collection $feedProviders;

    public function __construct()
    {
        $this->feedProviders = new ArrayCollection();
    }

    public function __toString(): string
    {
        return (string) $this->getTitle();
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

    /**
     * @return Collection<int, FeedProvider>
     */
    public function getFeedProviders(): Collection
    {
        return $this->feedProviders;
    }

    public function addFeedProvider(FeedProvider $feedProvider): static
    {
        if (!$this->feedProviders->contains($feedProvider)) {
            $this->feedProviders->add($feedProvider);
            $feedProvider->addCategory($this);
        }

        return $this;
    }

    public function removeFeedProvider(FeedProvider $feedProvider): static
    {
        if ($this->feedProviders->removeElement($feedProvider)) {
            $feedProvider->removeCategory($this);
        }

        return $this;
    }
}
