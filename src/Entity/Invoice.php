<?php

declare(strict_types=1);

namespace App\Entity;

use App\Accounting\Money;
use App\Repository\InvoiceRepository;
use DateTimeInterface;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: InvoiceRepository::class)]
class Invoice extends AbstractQuote
{
    #[ORM\Column(type: Types::DATE_MUTABLE, nullable: true)]
    private ?DateTimeInterface $startDate = null;
    #[ORM\Column(type: Types::DATE_MUTABLE, nullable: true)]
    private ?DateTimeInterface $endDate = null;
    #[ORM\Column(type: Types::DATE_MUTABLE, nullable: true)]
    private ?DateTimeInterface $dueDate = null;
    #[ORM\Column]
    private ?bool $Paid = false;
    /** Stamp duty (timbre fiscal), added after VAT. Null until saved: StampDutyListener fills it from Paramètres → Billing. */
    #[ORM\Column(nullable: true)]
    private ?float $stampDuty = null;
    /**
     * @var Collection<int, Signed>
     */
    #[ORM\OneToMany(mappedBy: 'invoice', targetEntity: Signed::class)]
    private Collection $signature;
    /** @var Collection<int, Payment> */
    #[ORM\OneToMany(targetEntity: Payment::class, mappedBy: 'invoice')]
    #[ORM\OrderBy(['date' => 'ASC'])]
    private Collection $payments;
    /** @var Collection<int, CreditNote> */
    #[ORM\OneToMany(targetEntity: CreditNote::class, mappedBy: 'invoice')]
    private Collection $creditNotes;
    public function getPrefix(): string
    {
        return 'FAC';
    }

    public function getStatus(): string
    {
        return match (true) {
            (bool) $this->Paid => 'paid',
            $this->dueDate !== null && $this->dueDate < new \DateTimeImmutable('today') => 'overdue',
            $this->sentAt !== null => 'sent',
            default => 'draft',
        };
    }

    public function __construct()
    {
        parent::__construct();
        $this->signature = new ArrayCollection();
        $this->payments = new ArrayCollection();
        $this->creditNotes = new ArrayCollection();
    }

    /** @return Collection<int, Payment> */
    public function getPayments(): Collection
    {
        return $this->payments;
    }

    /** @return Collection<int, CreditNote> */
    public function getCreditNotes(): Collection
    {
        return $this->creditNotes;
    }

    public function getStampDuty(): ?float
    {
        return $this->stampDuty;
    }

    public function setStampDuty(?float $stampDuty): static
    {
        $this->stampDuty = $stampDuty;

        return $this;
    }

    /** What has to be settled: the total, without the stamp duty (never given back) once credit notes cancel all the rest. */
    public function getDue(float $credited): float
    {
        $withoutStamp = $this->getTotal() - ($this->stampDuty ?? 0);

        return $withoutStamp > 0 && $credited >= $withoutStamp - 0.0005 ? Money::round($withoutStamp, $this->devise) : $this->getTotal();
    }

    /** Received so far (payments) plus credited (credit notes), with tax. */
    public function getSettled(): float
    {
        return round(array_sum($this->payments->map(static fn (Payment $p): float => $p->getAmount())->toArray())
            + array_sum($this->creditNotes->map(static fn (CreditNote $c): float => $c->getTotal())->toArray()), 3);
    }

    /** What the client still owes, with tax. */
    public function getBalance(): float
    {
        $credited = array_sum($this->creditNotes->map(static fn (CreditNote $c): float => $c->getTotal())->toArray());

        return Money::round($this->getDue($credited) - $this->getSettled(), $this->devise);
    }

    public function getDueDate(): ?DateTimeInterface
    {
        return $this->dueDate;
    }

    public function setDueDate(?DateTimeInterface $dueDate): static
    {
        $this->dueDate = $dueDate;
        return $this;
    }

    public function getStartDate(): ?DateTimeInterface
    {
        return $this->startDate;
    }

    public function setStartDate(?DateTimeInterface $startDate): void
    {
        $this->startDate = $startDate;
    }

    public function getEndDate(): ?DateTimeInterface
    {
        return $this->endDate;
    }

    public function setEndDate(?DateTimeInterface $endDate): void
    {
        $this->endDate = $endDate;
    }

    public function isPaid(): ?bool
    {
        return $this->Paid;
    }

    public function setPaid(bool $Paid): static
    {
        $this->Paid = $Paid;
        return $this;
    }

    /**
     * @return Collection<int, Signed>
     */
    public function getSignature(): Collection
    {
        return $this->signature;
    }

    public function addSignature(Signed $signature): static
    {
        if (!$this->signature->contains($signature)) {
            $this->signature->add($signature);
            $signature->setInvoice($this);
        }

        return $this;
    }

    public function removeSignature(Signed $signature): static
    {
        if ($this->signature->removeElement($signature)) {
            // set the owning side to null (unless already changed)
            if ($signature->getInvoice() === $this) {
                $signature->setInvoice(null);
            }
        }

        return $this;
    }
}
