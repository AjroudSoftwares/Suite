<?php

declare(strict_types=1);

namespace App\Entity;

use App\Entity\traits\UserTraitEntity;
use Doctrine\ORM\Mapping as ORM;
use Gedmo\Timestampable\Traits\TimestampableEntity;
use Symfony\Component\Validator\Constraints as Assert;

/** Someone to talk to at a client or prospect: the manager, the accountant who pays, the project lead. */
#[ORM\Entity]
#[ORM\Table(name: 'contact_person')]
class ContactPerson implements \Stringable
{
    use TimestampableEntity;
    use UserTraitEntity;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: AbstractProspect::class, inversedBy: 'people')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    #[Assert\NotNull]
    private ?AbstractProspect $prospect = null;

    #[ORM\Column(length: 120)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 120)]
    private string $name = '';

    #[ORM\Column(length: 120, nullable: true)]
    #[Assert\Length(max: 120)]
    private ?string $role = null;

    #[ORM\Column(length: 180, nullable: true)]
    #[Assert\Email]
    #[Assert\Length(max: 180)]
    private ?string $email = null;

    #[ORM\Column(length: 40, nullable: true)]
    #[Assert\Length(max: 40)]
    private ?string $phone = null;

    /** Who documents and reminders go to when the client has no email of its own. */
    #[ORM\Column(options: ['default' => false])]
    private bool $main = false;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getProspect(): ?AbstractProspect
    {
        return $this->prospect;
    }

    public function setProspect(?AbstractProspect $prospect): static
    {
        $this->prospect = $prospect;

        return $this;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(?string $name): static
    {
        $this->name = trim((string) $name);

        return $this;
    }

    public function getRole(): ?string
    {
        return $this->role;
    }

    public function setRole(?string $role): static
    {
        $this->role = $role === null || trim($role) === '' ? null : trim($role);

        return $this;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(?string $email): static
    {
        $this->email = $email === null || trim($email) === '' ? null : trim($email);

        return $this;
    }

    public function getPhone(): ?string
    {
        return $this->phone;
    }

    public function setPhone(?string $phone): static
    {
        $this->phone = $phone === null || trim($phone) === '' ? null : trim($phone);

        return $this;
    }

    public function isMain(): bool
    {
        return $this->main;
    }

    public function setMain(bool $main): static
    {
        $this->main = $main;

        return $this;
    }

    public function __toString(): string
    {
        return $this->role !== null ? $this->name . ' (' . $this->role . ')' : $this->name;
    }
}
