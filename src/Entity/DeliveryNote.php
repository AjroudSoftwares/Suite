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
 * Goods handed to a client (BL-0001), usually made from a quote or an invoice with the quantities still to deliver
 * (App\Service\Sales\DeliveryNotes). Printed without prices and signed on delivery; delivering takes its stock-tracked
 * products out of the stock, once.
 */
#[ORM\Entity]
#[ORM\Table(name: 'delivery_note')]
#[ORM\HasLifecycleCallbacks]
class DeliveryNote implements \Stringable
{
    use TimestampableEntity;
    use UserTraitEntity;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** Sequential, never restarted (BL-0001). */
    #[ORM\Column(unique: true)]
    private ?int $number = null;

    #[ORM\ManyToOne(targetEntity: AbstractProspect::class)]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    private ?AbstractProspect $prospect = null;

    /** The quote or invoice it was made from, if any. */
    #[ORM\ManyToOne(targetEntity: AbstractQuote::class)]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?AbstractQuote $document = null;

    #[ORM\Column(type: 'date_immutable')]
    #[Assert\NotNull]
    private ?\DateTimeImmutable $date;

    /** Set by *Deliver*: the stock went out that day. */
    #[ORM\Column(type: 'date_immutable', nullable: true)]
    private ?\DateTimeImmutable $deliveredAt = null;

    /** Printed on the note: where to deliver, when it differs from the client's address. */
    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $address = null;

    /** Printed on the note: carrier, packages, conditions… */
    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $notes = null;

    /** @var Collection<int, DeliveryNoteLine> */
    #[ORM\OneToMany(targetEntity: DeliveryNoteLine::class, mappedBy: 'deliveryNote', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC', 'id' => 'ASC'])]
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
        $last = (int) $em->createQuery('SELECT MAX(n.number) FROM ' . self::class . ' n')->getSingleScalarResult();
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
        return $this->number !== null ? sprintf('BL-%04d', $this->number) : '';
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNumber(): ?int
    {
        return $this->number;
    }

    /** "draft" until delivered. */
    public function getStatus(): string
    {
        return $this->deliveredAt !== null ? 'delivered' : 'draft';
    }

    public function isDelivered(): bool
    {
        return $this->deliveredAt !== null;
    }

    public function getProspect(): ?AbstractProspect
    {
        return $this->prospect;
    }

    public function setProspect(?AbstractProspect $prospect): static
    {
        $this->prospect = $prospect;

        return $this;
    }

    public function getDocument(): ?AbstractQuote
    {
        return $this->document;
    }

    public function setDocument(?AbstractQuote $document): static
    {
        $this->document = $document;

        return $this;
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

    public function getDeliveredAt(): ?\DateTimeImmutable
    {
        return $this->deliveredAt;
    }

    public function setDeliveredAt(?\DateTimeImmutable $deliveredAt): static
    {
        $this->deliveredAt = $deliveredAt;

        return $this;
    }

    public function getAddress(): ?string
    {
        return $this->address;
    }

    public function setAddress(?string $address): static
    {
        $this->address = $address;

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

    /** @return Collection<int, DeliveryNoteLine> */
    public function getLines(): Collection
    {
        return $this->lines;
    }

    public function addLine(DeliveryNoteLine $line): static
    {
        if (!$this->lines->contains($line)) {
            $this->lines->add($line);
            $line->setDeliveryNote($this);
        }

        return $this;
    }

    public function removeLine(DeliveryNoteLine $line): static
    {
        $this->lines->removeElement($line);

        return $this;
    }
}
