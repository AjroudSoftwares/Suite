<?php

declare(strict_types=1);

namespace App\Entity;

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
    /**
     * @var Collection<int, Signed>
     */
    #[ORM\OneToMany(mappedBy: 'invoice', targetEntity: Signed::class)]
    private Collection $signature;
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
