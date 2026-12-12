<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\QuoteRepository;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: QuoteRepository::class)]
class Quote extends AbstractQuote
{
    /** Set when the client accepts the quote in the client space. */
    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $acceptedAt = null;

    public function getPrefix(): string
    {
        return 'DEV';
    }

    public function getStatus(): string
    {
        return match (true) {
            $this->acceptedAt !== null => 'accepted',
            $this->sentAt !== null => 'sent',
            default => 'draft',
        };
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
