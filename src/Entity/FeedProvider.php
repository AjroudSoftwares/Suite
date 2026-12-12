<?php

declare(strict_types=1);

namespace App\Entity;

use App\Entity\traits\UserTraitEntity;
use App\Repository\FeedProviderRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Gedmo\Timestampable\Traits\TimestampableEntity;

#[ORM\Entity(repositoryClass: FeedProviderRepository::class)]
class FeedProvider
{
    use TimestampableEntity;
    use UserTraitEntity;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $link = null;
    /** @var Collection<int, FeedCategory> */
    #[ORM\ManyToMany(targetEntity: FeedCategory::class, inversedBy: 'feedProviders')]
    private Collection $categories;
    #[ORM\Column(nullable: true)]
    private ?bool $important = false;

    public function __construct()
    {
        $this->categories = new ArrayCollection();
    }

    public function __toString(): string
    {
        return (string) $this->getLink();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getLink(): ?string
    {
        return $this->link;
    }

    public function setLink(?string $link): static
    {
        $this->link = $link;
        return $this;
    }

    /**
     * @return Collection<int, FeedCategory>
     */
    public function getCategories(): Collection
    {
        return $this->categories;
    }
    public function getCategoriesNames(): string
    {
        $categories = $this->categories->map(static fn(FeedCategory $category) => $category->getTitle());
        return implode(', ', $categories->toArray());
    }
    public function addCategory(FeedCategory $category): static
    {
        if (!$this->categories->contains($category)) {
            $this->categories->add($category);
        }

        return $this;
    }

    public function removeCategory(FeedCategory $category): static
    {
        $this->categories->removeElement($category);
        return $this;
    }

    public function isImportant(): ?bool
    {
        return $this->important;
    }

    public function setImportant(?bool $important): static
    {
        $this->important = $important;
        return $this;
    }
}
