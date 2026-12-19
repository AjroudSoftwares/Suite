<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * A credit note (avoir): cancels all or part of an invoice, with its own number (AV-0001…) and lines. Its total
 * counts towards the invoice's settled amount (Invoice::getBalance()).
 */
#[ORM\Entity]
class CreditNote extends AbstractQuote
{
    /** The invoice it corrects. */
    #[ORM\ManyToOne(targetEntity: Invoice::class, inversedBy: 'creditNotes')]
    #[ORM\JoinColumn(name: 'credited_invoice_id', onDelete: 'SET NULL')]
    private ?Invoice $invoice = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $reason = null;

    public function getPrefix(): string
    {
        return 'AV';
    }

    public function getStatus(): string
    {
        return $this->sentAt !== null ? 'sent' : 'draft';
    }

    public function getInvoice(): ?Invoice
    {
        return $this->invoice;
    }

    public function setInvoice(?Invoice $invoice): static
    {
        $this->invoice = $invoice;
        if ($invoice !== null) {
            $this->prospect ??= $invoice->getProspect();
            $this->devise = $invoice->getDevise() ?? $this->devise;
            $this->tva = $this->tva ?: $invoice->getTva();
        }

        return $this;
    }

    public function getReason(): ?string
    {
        return $this->reason;
    }

    public function setReason(?string $reason): static
    {
        $this->reason = $reason;

        return $this;
    }
}
