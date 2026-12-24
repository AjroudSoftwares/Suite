<?php

declare(strict_types=1);

namespace App\Entity;

use App\Entity\traits\UserTraitEntity;
use Doctrine\ORM\Mapping as ORM;
use Gedmo\Timestampable\Traits\TimestampableEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A sales opportunity in the pipeline: who, how much, how likely, by when, at which stage. Closing it (won or lost)
 * sets closedAt.
 */
#[ORM\Entity]
#[ORM\Table(name: 'deal')]
#[ORM\Index(name: 'idx_deal_stage', columns: ['stage'])]
class Deal implements \Stringable, HasCurrency
{
    use TimestampableEntity;
    use UserTraitEntity;
    use HasCustomFields;

    public const array STAGES = ['lead', 'qualified', 'proposal', 'negotiation', 'won', 'lost'];

    /** Usual probability of each stage, in percent. */
    public const array STAGE_PROBABILITY = ['lead' => 10, 'qualified' => 25, 'proposal' => 50, 'negotiation' => 75, 'won' => 100, 'lost' => 0];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 180)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 180)]
    private ?string $title = null;

    #[ORM\ManyToOne(targetEntity: AbstractProspect::class)]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?AbstractProspect $prospect = null;

    #[ORM\Column(length: 20, options: ['default' => 'lead'])]
    #[Assert\Choice(choices: self::STAGES)]
    private string $stage = 'lead';

    /** Expected value before tax. */
    #[ORM\Column(nullable: true)]
    #[Assert\PositiveOrZero]
    private ?float $amount = null;

    #[ORM\Column(length: 3, options: ['default' => 'TND'])]
    #[Assert\Currency]
    private ?string $currency = null;

    /** Percent; empty = the stage's usual value. */
    #[ORM\Column(nullable: true)]
    #[Assert\Range(min: 0, max: 100)]
    private ?int $probability = null;

    #[ORM\Column(type: 'date_immutable', nullable: true)]
    private ?\DateTimeImmutable $expectedClose = null;

    #[ORM\ManyToOne(targetEntity: Quote::class)]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?Quote $quote = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?User $owner = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $closedAt = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $notes = null;

    public function __toString(): string
    {
        return (string) $this->title;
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

    public function getProspect(): ?AbstractProspect
    {
        return $this->prospect;
    }

    public function setProspect(?AbstractProspect $prospect): static
    {
        $this->prospect = $prospect;

        return $this;
    }

    public function getStage(): string
    {
        return $this->stage;
    }

    public function setStage(string $stage): static
    {
        $this->stage = $stage;
        $this->closedAt = \in_array($stage, ['won', 'lost'], true) ? ($this->closedAt ?? new \DateTimeImmutable()) : null;

        return $this;
    }

    public function getAmount(): ?float
    {
        return $this->amount;
    }

    public function setAmount(?float $amount): static
    {
        $this->amount = $amount;

        return $this;
    }

    public function getCurrency(): string
    {
        return $this->currency ?? '';
    }

    public function defaultCurrency(string $currency): void
    {
        $this->currency ??= $currency;
    }

    public function setCurrency(?string $currency): static
    {
        $this->currency = (string) $currency !== '' ? strtoupper((string) $currency) : null;

        return $this;
    }

    public function getProbability(): ?int
    {
        return $this->probability;
    }

    public function setProbability(?int $probability): static
    {
        $this->probability = $probability;

        return $this;
    }

    public function getExpectedClose(): ?\DateTimeImmutable
    {
        return $this->expectedClose;
    }

    public function setExpectedClose(?\DateTimeImmutable $expectedClose): static
    {
        $this->expectedClose = $expectedClose;

        return $this;
    }

    public function getQuote(): ?Quote
    {
        return $this->quote;
    }

    public function setQuote(?Quote $quote): static
    {
        $this->quote = $quote;

        return $this;
    }

    public function getOwner(): ?User
    {
        return $this->owner;
    }

    public function setOwner(?User $owner): static
    {
        $this->owner = $owner;

        return $this;
    }

    public function getClosedAt(): ?\DateTimeImmutable
    {
        return $this->closedAt;
    }

    public function getNotes(): ?string
    {
        return $this->notes;
    }

    public function setNotes(?string $notes): static
    {
        $this->notes = $notes;

        return $this;
    }

    public function isOpen(): bool
    {
        return !\in_array($this->stage, ['won', 'lost'], true);
    }

    /** Amount × probability (the stage's usual one when not set). */
    public function getWeightedAmount(): float
    {
        return round(($this->amount ?? 0) * ($this->probability ?? self::STAGE_PROBABILITY[$this->stage] ?? 0) / 100, 2);
    }
}
