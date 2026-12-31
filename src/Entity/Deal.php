<?php

declare(strict_types=1);

namespace App\Entity;

use App\Entity\traits\UserTraitEntity;
use Doctrine\ORM\Mapping as ORM;
use Gedmo\Timestampable\Traits\TimestampableEntity;
use App\Validator\DealStageExists;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A sales opportunity in the pipeline: who, how much, how likely, by when, at which stage. Closing it (won or lost)
 * sets closedAt; stageChangedAt tells how long it has been where it is.
 */
#[ORM\Entity]
#[ORM\Table(name: 'deal')]
#[ORM\Index(name: 'idx_deal_stage', columns: ['stage'])]
class Deal implements \Stringable, HasCurrency
{
    use TimestampableEntity;
    use UserTraitEntity;
    use HasCustomFields;

    /** The usual ones; Paramètres → Deal stages may replace the open ones (App\Service\Crm\DealStages). */
    public const array STAGES = ['lead', 'qualified', 'proposal', 'negotiation', 'won', 'lost'];

    /** Usual probability of each stage, in percent. */
    public const array STAGE_PROBABILITY = ['lead' => 10, 'qualified' => 25, 'proposal' => 50, 'negotiation' => 75, 'won' => 100, 'lost' => 0];

    public const array LOST_REASONS = ['price', 'competitor', 'budget', 'timing', 'need', 'no_answer', 'other'];

    /** Days at the same stage after which an open deal is shown as asleep. */
    public const int STALE_DAYS = 30;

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
    #[DealStageExists]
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

    /** Why it was lost; kept only while the deal is lost. */
    #[ORM\Column(length: 20, nullable: true)]
    #[Assert\Choice(choices: self::LOST_REASONS)]
    private ?string $lostReason = null;

    /** Empty until the first change of stage. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $stageChangedAt = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $notes = null;

    /** @var array<string, int> this install's, set by DealStageListener */
    private array $stageProbabilities = self::STAGE_PROBABILITY;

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
        if ($stage !== $this->stage) {
            $this->stageChangedAt = new \DateTimeImmutable();
        }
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

    public function getLostReason(): ?string
    {
        return $this->stage === 'lost' ? $this->lostReason : null;
    }

    public function setLostReason(?string $lostReason): static
    {
        $this->lostReason = $lostReason !== '' ? $lostReason : null;

        return $this;
    }

    public function getStageChangedAt(): ?\DateTimeImmutable
    {
        return $this->stageChangedAt;
    }

    /** Days at the current stage. */
    public function getStageDays(\DateTimeImmutable $now = new \DateTimeImmutable()): int
    {
        $since = $this->stageChangedAt ?? $this->createdAt;

        return $since !== null && $since < $now ? (int) $now->diff($since)->days : 0;
    }

    /** Open, and at the same stage for too long. */
    public function isStale(\DateTimeImmutable $now = new \DateTimeImmutable()): bool
    {
        return $this->isOpen() && $this->getStageDays($now) >= self::STALE_DAYS;
    }

    /** Open, and past its expected closing date. */
    public function isLate(\DateTimeImmutable $today = new \DateTimeImmutable('today')): bool
    {
        return $this->isOpen() && $this->expectedClose !== null && $this->expectedClose < $today;
    }

    public function isOpen(): bool
    {
        return !\in_array($this->stage, ['won', 'lost'], true);
    }

    /** @param array<string, int> $probabilities */
    public function setStageProbabilities(array $probabilities): void
    {
        $this->stageProbabilities = $probabilities;
    }

    /** Amount × probability (the stage's usual one when not set). */
    public function getWeightedAmount(): float
    {
        return round(($this->amount ?? 0) * ($this->probability ?? $this->stageProbabilities[$this->stage] ?? 0) / 100, 2);
    }
}
