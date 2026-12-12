<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\ClientRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Uid\Ulid;

/** A client can log in to the client space (/portal) with their email, once they have set a password from an emailed link. */
#[ORM\Entity(repositoryClass: ClientRepository::class)]
class Client extends AbstractProspect implements UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Column(type: 'ulid', nullable: true)]
    private ?Ulid $code;
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $password = null;

    public function __construct()
    {
        parent::__construct();
        $this->code = new Ulid();
    }
    public function getCode(): ?Ulid
    {
        return $this->code;
    }

    public function setCode(?Ulid $code): static
    {
        $this->code = $code;
        return $this;
    }

    public function getPassword(): ?string
    {
        return $this->password;
    }

    public function setPassword(?string $password): static
    {
        $this->password = $password;

        return $this;
    }

    public function getUserIdentifier(): string
    {
        return $this->getEmail() ?: throw new \LogicException('Client without an email.');
    }

    public function getRoles(): array
    {
        return ['ROLE_CLIENT'];
    }

    public function eraseCredentials(): void
    {
    }
}
