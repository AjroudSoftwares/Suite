<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/** One line of a purchase order. With a product, an empty description and price are filled from it when saved. */
#[ORM\Entity]
#[ORM\Table(name: 'purchase_order_line')]
#[ORM\HasLifecycleCallbacks]
class PurchaseOrderLine implements \Stringable
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: PurchaseOrder::class, inversedBy: 'lines')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    #[Assert\NotNull]
    private ?PurchaseOrder $purchaseOrder = null;

    #[ORM\ManyToOne(targetEntity: Product::class)]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?Product $product = null;

    #[ORM\Column(type: 'text', nullable: true)]
    #[Assert\When(expression: 'this.getProduct() === null', constraints: [new Assert\NotBlank()])]
    private ?string $description = null;

    #[ORM\Column(options: ['default' => 1])]
    #[Assert\Positive]
    private float $quantity = 1;

    /** How much of the quantity arrived so far (PurchaseOrders::receive()). */
    #[ORM\Column(options: ['default' => 0])]
    private float $received = 0;

    /** Free text: "pièce", "licence"… */
    #[ORM\Column(length: 20, nullable: true)]
    #[Assert\Length(max: 20)]
    private ?string $unit = null;

    /** Purchase price before tax, in the order's currency; empty = the product's purchase price. */
    #[ORM\Column(nullable: true)]
    #[Assert\PositiveOrZero]
    private ?float $unitPrice = null;

    #[ORM\PrePersist]
    #[ORM\PreUpdate]
    public function fillFromProduct(): void
    {
        if ($this->product === null) {
            return;
        }
        $this->description = (string) $this->description !== '' ? $this->description : $this->product->getName();
        $this->unit ??= $this->product->getUnit();
        $this->unitPrice ??= $this->product->getPurchasePrice();
    }

    public function __toString(): string
    {
        return (string) ($this->description ?? $this->product);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPurchaseOrder(): ?PurchaseOrder
    {
        return $this->purchaseOrder;
    }

    public function setPurchaseOrder(?PurchaseOrder $purchaseOrder): static
    {
        $this->purchaseOrder = $purchaseOrder;

        return $this;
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

    public function getReceived(): float
    {
        return $this->received;
    }

    public function setReceived(float $received): static
    {
        $this->received = $received;

        return $this;
    }

    /** Still expected. */
    public function getRemaining(): float
    {
        return max(0, round($this->quantity - $this->received, 3));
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

    public function getUnitPrice(): ?float
    {
        return $this->unitPrice;
    }

    public function setUnitPrice(?float $unitPrice): static
    {
        $this->unitPrice = $unitPrice;

        return $this;
    }

    /** Quantity × unit price, before tax. */
    public function getTotal(): float
    {
        return round($this->quantity * ($this->unitPrice ?? 0), 3);
    }
}
