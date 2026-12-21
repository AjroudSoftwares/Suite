<?php

declare(strict_types=1);

namespace App\Entity;

use App\Entity\traits\UserTraitEntity;
use Doctrine\ORM\Mapping as ORM;
use Gedmo\Timestampable\Traits\TimestampableEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A supplier invoice or a receipt the company paid or has to pay: which supplier, which reference, when, how much before tax,
 * the VAT rate, paid or not, and a photo of the original. Typed in the admin, or read from a scan by an AI agent
 * through the data API (then awaiting review with the mcp module).
 */
#[ORM\Entity]
#[ORM\Table(name: 'expense')]
#[ORM\Index(name: 'idx_expense_date', columns: ['date'])]
class Expense implements \Stringable, HasCurrency
{
    use TimestampableEntity;
    use UserTraitEntity;

    public const array CATEGORIES = ['software', 'hardware', 'hosting', 'services', 'rent', 'travel', 'office', 'taxes', 'other'];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Supplier::class, inversedBy: 'expenses')]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    private ?Supplier $supplier = null;

    /** The supplier's invoice or receipt number. */
    #[ORM\Column(length: 80, nullable: true)]
    #[Assert\Length(max: 80)]
    private ?string $reference = null;

    #[ORM\Column(length: 30, nullable: true)]
    #[Assert\Choice(choices: self::CATEGORIES)]
    private ?string $category = null;

    #[ORM\Column(type: 'date_immutable')]
    #[Assert\NotNull]
    private ?\DateTimeImmutable $date = null;

    #[ORM\Column(type: 'date_immutable', nullable: true)]
    private ?\DateTimeImmutable $dueDate = null;

    /** Before tax. */
    #[ORM\Column]
    #[Assert\NotNull]
    private ?float $amount = null;

    /** VAT rate (0.19 = 19 %). */
    #[ORM\Column(options: ['default' => 0])]
    #[Assert\Range(min: 0, max: 1)]
    private float $tva = 0;

    /** Stamp duty (timbre fiscal) on the supplier's invoice, added after VAT. */
    #[ORM\Column(nullable: true)]
    #[Assert\PositiveOrZero]
    private ?float $stampDuty = null;

    #[ORM\Column(length: 3, options: ['default' => 'TND'])]
    #[Assert\Currency]
    private ?string $currency = null;

    #[ORM\Column(type: 'date_immutable', nullable: true)]
    private ?\DateTimeImmutable $paidAt = null;

    /** Photo or screenshot of the original: a key of the private files (App\Backoffice\MediaStorage). */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $receipt = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $notes = null;

    public function __toString(): string
    {
        return trim($this->supplier?->getName() . ' ' . $this->reference);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getSupplier(): ?Supplier
    {
        return $this->supplier;
    }

    public function setSupplier(?Supplier $supplier): self
    {
        $this->supplier = $supplier;

        return $this;
    }

    public function getReference(): ?string
    {
        return $this->reference;
    }

    public function setReference(?string $reference): self
    {
        $this->reference = $reference;

        return $this;
    }

    public function getCategory(): ?string
    {
        return $this->category;
    }

    public function setCategory(?string $category): self
    {
        $this->category = $category;

        return $this;
    }

    public function getDate(): ?\DateTimeImmutable
    {
        return $this->date;
    }

    public function setDate(?\DateTimeImmutable $date): self
    {
        $this->date = $date;

        return $this;
    }

    public function getDueDate(): ?\DateTimeImmutable
    {
        return $this->dueDate;
    }

    public function setDueDate(?\DateTimeImmutable $dueDate): self
    {
        $this->dueDate = $dueDate;

        return $this;
    }

    public function getAmount(): ?float
    {
        return $this->amount;
    }

    public function setAmount(?float $amount): self
    {
        $this->amount = $amount;

        return $this;
    }

    public function getTva(): float
    {
        return $this->tva;
    }

    public function setTva(?float $tva): self
    {
        $this->tva = $tva ?? 0;

        return $this;
    }

    public function getStampDuty(): ?float
    {
        return $this->stampDuty;
    }

    public function setStampDuty(?float $stampDuty): self
    {
        $this->stampDuty = $stampDuty;

        return $this;
    }

    /** What the supplier is paid: amount, VAT and stamp duty. */
    public function getTotal(): float
    {
        return round(($this->amount ?? 0) * (1 + $this->tva) + ($this->stampDuty ?? 0), 3);
    }

    public function getCurrency(): string
    {
        return $this->currency ?? '';
    }

    public function defaultCurrency(string $currency): void
    {
        $this->currency ??= $currency;
    }

    public function setCurrency(?string $currency): self
    {
        $this->currency = (string) $currency !== '' ? strtoupper((string) $currency) : null;

        return $this;
    }

    public function getPaidAt(): ?\DateTimeImmutable
    {
        return $this->paidAt;
    }

    public function setPaidAt(?\DateTimeImmutable $paidAt): self
    {
        $this->paidAt = $paidAt;

        return $this;
    }

    public function isPaid(): bool
    {
        return $this->paidAt !== null;
    }

    public function getReceipt(): ?string
    {
        return $this->receipt;
    }

    public function setReceipt(?string $receipt): self
    {
        $this->receipt = $receipt;

        return $this;
    }

    public function getNotes(): ?string
    {
        return $this->notes;
    }

    public function setNotes(?string $notes): self
    {
        $this->notes = $notes;

        return $this;
    }
}
