<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\QuoteRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: QuoteRepository::class)]
class Quote extends AbstractQuote
{
    /** Set when the client accepts the quote in the client space. */
    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $acceptedAt = null;

    /** Last day the offer stands (QuoteValidityListener sets it from Paramètres → Billing); after it, a sent quote is expired. */
    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $validUntil = null;

    public function getPrefix(): string
    {
        return 'DEV';
    }

    public function getStatus(): string
    {
        return match (true) {
            $this->acceptedAt !== null => 'accepted',
            $this->sentAt !== null && $this->isExpired() => 'expired',
            $this->sentAt !== null => 'sent',
            default => 'draft',
        };
    }

    /** The validity date has passed (the quote can no longer be accepted online). */
    public function isExpired(?DateTimeImmutable $today = null): bool
    {
        return $this->validUntil !== null && $this->validUntil < ($today ?? new DateTimeImmutable('today'));
    }

    public function getValidUntil(): ?DateTimeImmutable
    {
        return $this->validUntil;
    }

    public function setValidUntil(?DateTimeImmutable $validUntil): static
    {
        $this->validUntil = $validUntil?->setTime(0, 0);

        return $this;
    }

    public function getAcceptedAt(): ?DateTimeImmutable
    {
        return $this->acceptedAt;
    }

    public function setAcceptedAt(?DateTimeImmutable $acceptedAt): static
    {
        $this->acceptedAt = $acceptedAt;

        return $this;
    }
}
