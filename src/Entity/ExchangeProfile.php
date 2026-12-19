<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * A saved import (later export) profile of an admin: how a client's files map to our fields, shared by every user.
 * Read and written only by App\Exchange\DoctrineExchangeStore.
 */
#[ORM\Entity]
#[ORM\Table(name: 'exchange_profile')]
#[ORM\UniqueConstraint(name: 'uniq_exchange_profile', columns: ['resource', 'kind', 'name'])]
class ExchangeProfile
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $updatedAt;

    /** @param array<mixed> $settings */
    public function __construct(
        #[ORM\Column(length: 60)]
        private string $resource,
        #[ORM\Column(length: 120)]
        private string $name,
        #[ORM\Column(type: 'json')]
        private array $settings,
        #[ORM\Column(length: 10, options: ['default' => 'import'])]
        private string $kind = 'import',
    ) {
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getResource(): string
    {
        return $this->resource;
    }

    public function getKind(): string
    {
        return $this->kind;
    }

    public function getName(): string
    {
        return $this->name;
    }

    /** @return array<mixed> */
    public function getSettings(): array
    {
        return $this->settings;
    }

    /** @param array<mixed> $settings */
    public function setSettings(array $settings): void
    {
        $this->settings = $settings;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
