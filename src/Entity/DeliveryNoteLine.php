<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/** One line of a delivery note: a product of the price list, or a free description, and the quantity handed over. */
#[ORM\Entity]
#[ORM\Table(name: 'delivery_note_line')]
class DeliveryNoteLine implements \Stringable
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: DeliveryNote::class, inversedBy: 'lines')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    #[Assert\NotNull]
    private ?DeliveryNote $deliveryNote = null;

    #[ORM\ManyToOne(targetEntity: Product::class)]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?Product $product = null;

    #[ORM\Column(type: 'text', nullable: true)]
    #[Assert\When(expression: 'this.getProduct() === null', constraints: [new Assert\NotBlank()])]
    private ?string $description = null;

    #[ORM\Column(options: ['default' => 1])]
    #[Assert\Positive]
    private float $quantity = 1;

    #[ORM\Column(length: 20, nullable: true)]
    #[Assert\Length(max: 20)]
    private ?string $unit = null;

    #[ORM\Column(options: ['default' => 0])]
    private int $position = 0;

    public function __toString(): string
    {
        return trim(sprintf('%g %s %s', $this->quantity, (string) $this->unit, $this->getLabel()));
    }

    /** What is printed: the description, else the product's name. */
    public function getLabel(): string
    {
        return (string) ($this->description ?: $this->product?->getName());
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDeliveryNote(): ?DeliveryNote
    {
        return $this->deliveryNote;
    }

    public function setDeliveryNote(?DeliveryNote $deliveryNote): static
    {
        $this->deliveryNote = $deliveryNote;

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

    public function setQuantity(float $quantity): static
    {
        $this->quantity = $quantity;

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

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): static
    {
        $this->position = $position;

        return $this;
    }
}
