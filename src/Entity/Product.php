<?php

declare(strict_types=1);

namespace App\Entity;

use App\Entity\traits\UserTraitEntity;
use Doctrine\ORM\Mapping as ORM;
use Gedmo\Timestampable\Traits\TimestampableEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * What the business sells or buys, with its price list entry: lines of quotes and invoices can point to it. When
 * stock is tracked, its level is the sum of its stock movements (BalancesListener). PublicContent: the shop module shows it.
 */
#[ORM\Entity]
#[ORM\Table(name: 'product')]
class Product implements \Stringable, PublicContent
{
    use TimestampableEntity;
    use UserTraitEntity;
    use HasCustomFields;

    public const array TYPES = ['product', 'service'];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 180)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 180)]
    private ?string $name = null;

    /** Internal reference or barcode. */
    #[ORM\Column(length: 60, nullable: true)]
    private ?string $sku = null;

    #[ORM\Column(length: 20, options: ['default' => 'service'])]
    #[Assert\Choice(choices: self::TYPES)]
    private string $type = 'service';

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $description = null;

    /** Free text: "jour", "h", "pièce"… */
    #[ORM\Column(length: 20, nullable: true)]
    private ?string $unit = null;

    /** Selling price before tax. */
    #[ORM\Column(options: ['default' => 0])]
    #[Assert\PositiveOrZero]
    private float $unitPrice = 0;

    /** Cost before tax, for margins. */
    #[ORM\Column(nullable: true)]
    #[Assert\PositiveOrZero]
    private ?float $purchasePrice = null;

    /** VAT rate (0.19 = 19 %). */
    #[ORM\Column(options: ['default' => 0])]
    #[Assert\Range(min: 0, max: 1)]
    private float $tva = 0;

    #[ORM\Column(options: ['default' => false])]
    private bool $stockTracked = false;

    /** Set from the stock movements. */
    #[ORM\Column(options: ['default' => 0])]
    private float $stock = 0;

    /** Below this level the product is flagged. */
    #[ORM\Column(nullable: true)]
    private ?float $stockAlert = null;

    #[ORM\Column(options: ['default' => true])]
    private bool $active = true;

    public function __toString(): string
    {
        return (string) $this->name;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(?string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getSku(): ?string
    {
        return $this->sku;
    }

    public function setSku(?string $sku): static
    {
        $this->sku = $sku;

        return $this;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function setType(string $type): static
    {
        $this->type = $type;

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

    public function getUnit(): ?string
    {
        return $this->unit;
    }

    public function setUnit(?string $unit): static
    {
        $this->unit = $unit;

        return $this;
    }

    public function getUnitPrice(): float
    {
        return $this->unitPrice;
    }

    public function setUnitPrice(float $unitPrice): static
    {
        $this->unitPrice = $unitPrice;

        return $this;
    }

    public function getPurchasePrice(): ?float
    {
        return $this->purchasePrice;
    }

    public function setPurchasePrice(?float $purchasePrice): static
    {
        $this->purchasePrice = $purchasePrice;

        return $this;
    }

    public function getTva(): float
    {
        return $this->tva;
    }

    public function setTva(float $tva): static
    {
        $this->tva = $tva;

        return $this;
    }

    public function isStockTracked(): bool
    {
        return $this->stockTracked;
    }

    public function setStockTracked(bool $stockTracked): static
    {
        $this->stockTracked = $stockTracked;

        return $this;
    }

    public function getStock(): float
    {
        return $this->stock;
    }

    public function setStock(float $stock): static
    {
        $this->stock = $stock;

        return $this;
    }

    public function getStockAlert(): ?float
    {
        return $this->stockAlert;
    }

    public function setStockAlert(?float $stockAlert): static
    {
        $this->stockAlert = $stockAlert;

        return $this;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function setActive(bool $active): static
    {
        $this->active = $active;

        return $this;
    }

    public function isLowStock(): bool
    {
        return $this->stockTracked && ($this->stock < 0 || ($this->stockAlert !== null && $this->stock <= $this->stockAlert));
    }
}
