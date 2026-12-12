<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\MeetingRepository;
use DateMalformedStringException;
use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(MeetingRepository::class)]
class Meeting extends Contact
{
    #[ORM\ManyToOne(targetEntity: AbstractProspect::class, inversedBy: 'meetings')]
    private ?AbstractProspect $prospect = null;
    #[ORM\ManyToOne(inversedBy: 'meetings')]
    private ?Service $service = null;
    /** @var list<string|array{date?: string, timezone?: string}>|null 'Y-m-d H:i', or PHP's date array in older rows */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $dates = null;
    #[ORM\Column(type: Types::DATETIME_MUTABLE, nullable: true)]
    private ?DateTimeInterface $confirmDate = null;
    /** @var list<string>|null one entry per line */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $notes = null;
    public function getProspect(): ?AbstractProspect
    {
        return $this->prospect;
    }

    public function setProspect(?AbstractProspect $prospect): static
    {
        $this->prospect = $prospect;
        return $this;
    }

    public function getService(): ?Service
    {
        return $this->service;
    }

    public function setService(?Service $service): static
    {
        $this->service = $service;
        return $this;
    }

    /** @return DateTimeImmutable[] */
    public function getDates(): array
    {
        $dates = [];
        foreach ($this->dates ?? [] as $date) {
            // Older rows hold PHP's own date format: {"date": "...", "timezone": "..."}
            $value = is_array($date) ? ($date['date'] ?? '') : (string) $date;
            try {
                $dates[] = new DateTimeImmutable($value === '' ? throw new DateMalformedStringException() : $value);
            } catch (DateMalformedStringException) {
                // not a date: skip it
            }
        }

        return $dates;
    }

    /** @param iterable<DateTimeInterface|null>|null $dates */
    public function setDates(?iterable $dates): static
    {
        $this->dates = [];
        foreach ($dates ?? [] as $date) {
            if ($date !== null) {
                $this->dates[] = $date->format('Y-m-d H:i');
            }
        }

        return $this;
    }

    public function getDatesText(): string
    {
        return implode(', ', array_map(static fn(DateTimeImmutable $date) => $date->format('d/m/Y H:i'), $this->getDates()));
    }

    public function getConfirmDate(): ?DateTimeInterface
    {
        return $this->confirmDate;
    }

    public function setConfirmDate(?DateTimeInterface $confirmDate): static
    {
        $this->confirmDate = $confirmDate;
        return $this;
    }

    public function getNotes(): string
    {
        return implode("\n", array_filter($this->notes ?? [], is_string(...)));
    }

    public function setNotes(?string $notes): static
    {
        $this->notes = $notes === null ? null : (preg_split('/\R/', $notes) ?: [$notes]);

        return $this;
    }
}
