<?php

declare(strict_types=1);

namespace App\Entity;

use App\Accounting\Money;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * One line of a quote, an invoice or a credit note: what, how many, at what unit price (before tax). When a document has lines, its
 * amount is their sum (DocumentTotalsListener); the VAT rate stays on the document. Documents without lines keep the
 * amount typed in, so those created before lines existed are unchanged.
 */
#[ORM\Entity]
#[ORM\Table(name: 'document_line')]
class DocumentLine implements \Stringable
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: AbstractQuote::class, inversedBy: 'lines')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?AbstractQuote $document = null;

    /** The catalogue entry this line sells, if any (description and price stay editable on the line). */
    #[ORM\ManyToOne(targetEntity: Product::class)]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?Product $product = null;

    /** Order on the document, lowest first. */
    #[ORM\Column(options: ['default' => 0])]
    private int $position = 0;

    #[ORM\Column(type: 'text')]
    #[Assert\NotBlank]
    private ?string $description = null;

    #[ORM\Column(options: ['default' => 1])]
    #[Assert\PositiveOrZero]
    private float $quantity = 1;

    /** Free text: "jour", "h", "licence"… */
    #[ORM\Column(length: 20, nullable: true)]
    private ?string $unit = null;

    /** Before tax, in the document's currency. */
    #[ORM\Column(options: ['default' => 0])]
    private float $unitPrice = 0;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDocument(): ?AbstractQuote
    {
        return $this->document;
    }

    public function getProduct(): ?Product
    {
        return $this->product;
    }

    public function setProduct(?Product $product): static
    {
        $this->product = $product;

        return $this;
    }

    public function setDocument(?AbstractQuote $document): static
    {
        $this->document = $document;

        return $this;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(?int $position): static
    {
        $this->position = $position ?? 0;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getQuantity(): float
    {
        return $this->quantity;
    }

    public function setQuantity(?float $quantity): static
    {
        $this->quantity = $quantity ?? 0;

        return $this;
    }

    public function getUnit(): ?string
    {
        return $this->unit;
    }

    public function setUnit(?string $unit): static
    {
        $this->unit = $unit !== '' ? $unit : null;

        return $this;
    }

    public function getUnitPrice(): float
    {
        return $this->unitPrice;
    }

    public function setUnitPrice(?float $unitPrice): static
    {
        $this->unitPrice = $unitPrice ?? 0;

        return $this;
    }

    /** Quantity × unit price, before tax. */
    public function getTotal(): float
    {
        return Money::round($this->quantity * $this->unitPrice, $this->document?->getDevise());
    }

    public function __toString(): string
    {
        return (string) $this->description;
    }
}
