<?php

declare(strict_types=1);

namespace App\Entity;

use App\Entity\traits\UserTraitEntity;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Event\PrePersistEventArgs;
use Doctrine\ORM\Mapping as ORM;
use Gedmo\Timestampable\Traits\TimestampableEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Goods or services ordered from a supplier. Receiving it adds its products to the stock, and the supplier's invoice
 * becomes an expense (App\Service\Purchases\PurchaseOrders). Its amount is the sum of its lines.
 */
#[ORM\Entity]
#[ORM\Table(name: 'purchase_order')]
#[ORM\HasLifecycleCallbacks]
class PurchaseOrder implements \Stringable, HasCurrency
{
    use TimestampableEntity;
    use UserTraitEntity;

    public const array STATUSES = ['draft', 'ordered', 'partial', 'received', 'cancelled'];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** Sequential, never restarted (BC-0001). */
    #[ORM\Column(unique: true)]
    private ?int $number = null;

    #[ORM\ManyToOne(targetEntity: Supplier::class)]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    private ?Supplier $supplier = null;

    /** Changed by the admin's buttons. "partial": some of it arrived; "received": nothing more is expected. */
    #[ORM\Column(length: 20, options: ['default' => 'draft'])]
    #[Assert\Choice(choices: self::STATUSES)]
    private string $status = 'draft';

    #[ORM\Column(type: 'date_immutable')]
    #[Assert\NotNull]
    private ?\DateTimeImmutable $date;

    #[ORM\Column(type: 'date_immutable', nullable: true)]
    private ?\DateTimeImmutable $expectedDate = null;

    /** When nothing more was expected: everything arrived, or the rest was given up. */
    #[ORM\Column(type: 'date_immutable', nullable: true)]
    private ?\DateTimeImmutable $receivedAt = null;

    /** When it was last emailed to the supplier. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $sentAt = null;

    /** VAT rate (0.19 = 19 %). */
    #[ORM\Column(options: ['default' => 0])]
    #[Assert\Range(min: 0, max: 1)]
    private float $tva = 0;

    #[ORM\Column(length: 3, options: ['default' => 'TND'])]
    #[Assert\Currency]
    private ?string $currency = null;

    /** Printed on the order: delivery address, conditions… */
    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $notes = null;

    /** The supplier's invoice, once recorded. */
    #[ORM\ManyToOne(targetEntity: Expense::class)]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?Expense $expense = null;

    /** @var Collection<int, PurchaseOrderLine> */
    #[ORM\OneToMany(targetEntity: PurchaseOrderLine::class, mappedBy: 'purchaseOrder', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['id' => 'ASC'])]
    private Collection $lines;

    public function __construct()
    {
        $this->lines = new ArrayCollection();
        $this->date = new \DateTimeImmutable('today');
    }

    #[ORM\PrePersist]
    public function assignNumber(PrePersistEventArgs $args): void
    {
        if ($this->number !== null) {
            return;
        }
        $em = $args->getObjectManager();
        $last = (int) $em->createQuery('SELECT MAX(o.number) FROM ' . self::class . ' o')->getSingleScalarResult();
        // Orders persisted but not saved yet already hold a number.
        foreach ($em->getUnitOfWork()->getScheduledEntityInsertions() as $pending) {
            if ($pending instanceof self && $pending !== $this) {
                $last = max($last, (int) $pending->number);
            }
        }
        $this->number = $last + 1;
    }

    public function __toString(): string
    {
        return $this->getReference();
    }

    public function getReference(): string
    {
        return $this->number !== null ? sprintf('BC-%04d', $this->number) : '';
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNumber(): ?int
    {
        return $this->number;
    }

    public function getSupplier(): ?Supplier
    {
        return $this->supplier;
    }

    public function setSupplier(?Supplier $supplier): static
    {
        $this->supplier = $supplier;

        return $this;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function setStatus(?string $status): static
    {
        $this->status = $status ?? 'draft';

        return $this;
    }

    public function isReceived(): bool
    {
        return $this->receivedAt !== null;
    }

    public function getDate(): ?\DateTimeImmutable
    {
        return $this->date;
    }

    public function setDate(?\DateTimeImmutable $date): static
    {
        $this->date = $date;

        return $this;
    }

    public function getExpectedDate(): ?\DateTimeImmutable
    {
        return $this->expectedDate;
    }

    public function setExpectedDate(?\DateTimeImmutable $expectedDate): static
    {
        $this->expectedDate = $expectedDate;

        return $this;
    }

    public function getReceivedAt(): ?\DateTimeImmutable
    {
        return $this->receivedAt;
    }

    /** Nothing more is expected (PurchaseOrders). */
    public function complete(\DateTimeImmutable $date): static
    {
        $this->receivedAt = $date;
        $this->status = 'received';

        return $this;
    }

    /** At least one line arrived, in part or in full. */
    public function hasReceipts(): bool
    {
        return $this->lines->exists(static fn (int $i, PurchaseOrderLine $line): bool => $line->getReceived() > 0);
    }

    public function getSentAt(): ?\DateTimeImmutable
    {
        return $this->sentAt;
    }

    public function setSentAt(?\DateTimeImmutable $sentAt): static
    {
        $this->sentAt = $sentAt;

        return $this;
    }

    public function getTva(): float
    {
        return $this->tva;
    }

    public function setTva(?float $tva): static
    {
        $this->tva = $tva ?? 0;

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

    public function getNotes(): ?string
    {
        return $this->notes;
    }

    public function setNotes(?string $notes): static
    {
        $this->notes = $notes;

        return $this;
    }

    public function getExpense(): ?Expense
    {
        return $this->expense;
    }

    public function setExpense(?Expense $expense): static
    {
        $this->expense = $expense;

        return $this;
    }

    /** @return Collection<int, PurchaseOrderLine> */
    public function getLines(): Collection
    {
        return $this->lines;
    }

    public function addLine(PurchaseOrderLine $line): static
    {
        if (!$this->lines->contains($line)) {
            $this->lines->add($line);
            $line->setPurchaseOrder($this);
        }

        return $this;
    }

    public function removeLine(PurchaseOrderLine $line): static
    {
        $this->lines->removeElement($line);

        return $this;
    }

    /** Before tax. */
    public function getAmount(): float
    {
        return round(array_sum($this->lines->map(static fn (PurchaseOrderLine $line): float => $line->getTotal())->toArray()), 3);
    }

    public function getTaxAmount(): float
    {
        return round($this->getAmount() * $this->tva, 3);
    }

    /** With VAT. */
    public function getTotal(): float
    {
        return round($this->getAmount() + $this->getTaxAmount(), 3);
    }
}
