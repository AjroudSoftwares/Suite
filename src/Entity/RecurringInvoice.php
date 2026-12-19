<?php

declare(strict_types=1);

namespace App\Entity;

use App\Entity\traits\UserTraitEntity;
use Doctrine\ORM\Mapping as ORM;
use Gedmo\Timestampable\Traits\TimestampableEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * An invoice that repeats: every month, quarter or year, the hourly tick copies the template invoice (client, lines,
 * rate, currency) into a new draft dated for the next period (App\Service\Billing\RecurringInvoices). The drafts are
 * checked and sent by hand. Its own table, so invoices keep working before the migration runs.
 */
#[ORM\Entity]
#[ORM\Table(name: 'recurring_invoice')]
#[ORM\Index(name: 'idx_recurring_invoice_next', columns: ['active', 'next_date'])]
class RecurringInvoice implements \Stringable
{
    use TimestampableEntity;
    use UserTraitEntity;

    public const array FREQUENCIES = ['month' => '+1 month', 'quarter' => '+3 months', 'year' => '+1 year'];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** The invoice copied each time. */
    #[ORM\ManyToOne(targetEntity: Invoice::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    #[Assert\NotNull]
    private ?Invoice $template = null;

    #[ORM\Column(length: 10, options: ['default' => 'month'])]
    #[Assert\Choice(choices: ['month', 'quarter', 'year'])]
    private string $frequency = 'month';

    /** When the next invoice is created; moves one period ahead each time. */
    #[ORM\Column(type: 'date_immutable')]
    #[Assert\NotNull]
    private ?\DateTimeImmutable $nextDate = null;

    #[ORM\Column(options: ['default' => true])]
    private bool $active = true;

    /** The last invoice created from the template. */
    #[ORM\ManyToOne(targetEntity: Invoice::class)]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?Invoice $lastInvoice = null;

    /** Invoices created so far. */
    #[ORM\Column(options: ['default' => 0])]
    private int $created = 0;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTemplate(): ?Invoice
    {
        return $this->template;
    }

    public function setTemplate(?Invoice $template): static
    {
        $this->template = $template;

        return $this;
    }

    public function getFrequency(): string
    {
        return $this->frequency;
    }

    public function setFrequency(?string $frequency): static
    {
        $this->frequency = $frequency ?? 'month';

        return $this;
    }

    public function getNextDate(): ?\DateTimeImmutable
    {
        return $this->nextDate;
    }

    public function setNextDate(?\DateTimeImmutable $nextDate): static
    {
        $this->nextDate = $nextDate;

        return $this;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function setActive(?bool $active): static
    {
        $this->active = (bool) $active;

        return $this;
    }

    public function getLastInvoice(): ?Invoice
    {
        return $this->lastInvoice;
    }

    public function setLastInvoice(?Invoice $lastInvoice): static
    {
        $this->lastInvoice = $lastInvoice;

        return $this;
    }

    public function getCreated(): int
    {
        return $this->created;
    }

    public function setCreated(?int $created): static
    {
        $this->created = (int) $created;

        return $this;
    }

    /** The date one period after the given one. */
    public function after(\DateTimeInterface $date): \DateTimeImmutable
    {
        return \DateTimeImmutable::createFromInterface($date)->modify(self::FREQUENCIES[$this->frequency] ?? '+1 month');
    }

    public function __toString(): string
    {
        return (string) $this->template . ' (' . $this->frequency . ')';
    }
}
