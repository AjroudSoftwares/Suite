<?php

declare(strict_types=1);

namespace App\Entity;

use App\Entity\traits\UserTraitEntity;
use App\Repository\AdminRepository;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Doctrine\ORM\Mapping\DiscriminatorColumn;
use Doctrine\ORM\Mapping\DiscriminatorMap;
use Doctrine\ORM\Mapping\InheritanceType;
use Gedmo\Timestampable\Traits\TimestampableEntity;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

#[ORM\Entity(repositoryClass: AdminRepository::class)]
#[ORM\Table(name: '`user`')]
#[InheritanceType('SINGLE_TABLE')]
#[DiscriminatorColumn(name: 'discr', type: 'string')]
#[DiscriminatorMap(['admin' => Admin::class])]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    use TimestampableEntity;
    use UserTraitEntity;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;
    #[ORM\Column(length: 180, unique: true)]
    private ?string $username = null;
    /** @var list<string> */
    #[ORM\Column]
    private array $roles = [];
    #[ORM\Column]
    private ?string $password = null;
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $email = null;
    /** @var Collection<int, FeedCategory> */
    #[ORM\OneToMany(mappedBy: 'createdBy', targetEntity: FeedCategory::class)]
    private Collection $feedCategories;
    /** @var Collection<int, FeedProvider> */
    #[ORM\OneToMany(mappedBy: 'createdBy', targetEntity: FeedProvider::class)]
    private Collection $feedProviders;
    #[ORM\Column(nullable: true)]
    private ?bool $isConfirmed = null;
    #[ORM\Column(nullable: true)]
    private ?bool $isActive = null;
    public function __toString(): string
    {
        return $this->getUserIdentifier();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUsername(): ?string
    {
        return $this->username;
    }

    public function setUsername(string $username): static
    {
        $this->username = $username;
        return $this;
    }

    /**
     * A visual identifier that represents this user.
     *
     * @see UserInterface
     */
    public function getUserIdentifier(): string
    {
        return $this->username ?: throw new \LogicException('User without a username.');
    }

    /**
     * @see UserInterface
     */
    public function getRoles(): array
    {
        $roles = $this->roles;
        // guarantee every user at least has ROLE_USER
        $roles[] = 'ROLE_USER';
        return array_unique($roles);
    }

    /** @param list<string> $roles */
    public function setRoles(array $roles): static
    {
        $this->roles = $roles;
        return $this;
    }

    /**
     * @see PasswordAuthenticatedUserInterface
     */
    public function getPassword(): ?string
    {
        return $this->password;
    }

    public function setPassword(string $password): static
    {
        $this->password = $password;
        return $this;
    }

    /**
     * @see UserInterface
     */
    public function eraseCredentials(): void
    {
        // If you store any temporary, sensitive data on the user, clear it here
        // $this->plainPassword = null;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(?string $email): static
    {
        $this->email = $email;
        return $this;
    }

    /** @return Collection<int, FeedCategory> */
    public function getFeedCategories(): Collection
    {
        return $this->feedCategories;
    }

    /** @param Collection<int, FeedCategory> $feedCategories */
    public function setFeedCategories(Collection $feedCategories): void
    {
        $this->feedCategories = $feedCategories;
    }

    /** @return Collection<int, FeedProvider> */
    public function getFeedProviders(): Collection
    {
        return $this->feedProviders;
    }

    /** @param Collection<int, FeedProvider> $feedProviders */
    public function setFeedProviders(Collection $feedProviders): void
    {
        $this->feedProviders = $feedProviders;
    }

    public function isIsConfirmed(): ?bool
    {
        return $this->isConfirmed;
    }

    public function setIsConfirmed(?bool $isConfirmed): static
    {
        $this->isConfirmed = $isConfirmed;
        return $this;
    }

    public function isIsActive(): ?bool
    {
        return $this->isActive;
    }

    public function setIsActive(?bool $isActive): static
    {
        $this->isActive = $isActive;
        return $this;
    }
}
