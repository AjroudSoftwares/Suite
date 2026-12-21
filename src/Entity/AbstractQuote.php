<?php

declare(strict_types=1);

namespace App\Entity;

use App\Accounting\Money;
use App\Entity\traits\UserTraitEntity;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Event\PrePersistEventArgs;
use Doctrine\ORM\Mapping as ORM;
use Doctrine\ORM\Mapping\DiscriminatorColumn;
use Doctrine\ORM\Mapping\DiscriminatorMap;
use Doctrine\ORM\Mapping\InheritanceType;
use Gedmo\Timestampable\Traits\TimestampableEntity;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Uid\Ulid;

#[ORM\Entity]
#[ORM\Table(name: 'quote')]
#[ORM\UniqueConstraint(name: 'uniq_quote_number', columns: ['discr', 'number'])]
#[ORM\HasLifecycleCallbacks]
#[InheritanceType('SINGLE_TABLE')]
#[DiscriminatorColumn(name: 'discr', type: 'string')]
#[DiscriminatorMap(['quote' => Quote::class, 'invoice' => Invoice::class, 'credit_note' => CreditNote::class])]
abstract class AbstractQuote implements HasCurrency
{
    use TimestampableEntity;
    use UserTraitEntity;

    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: 'doctrine.ulid_generator')]
    #[ORM\Column(type: UlidType::NAME, unique: true)]
    protected ?Ulid $id = null;
    /** Sequential per type, never restarted (FAC-0001, DEV-0001). Null on documents created before numbering: they keep their id as reference. */
    #[ORM\Column(nullable: true)]
    protected ?int $number = null;
    /** When it was first emailed to the client: its issue date for VAT and the journals; sending it again (a reminder) keeps it. */
    #[ORM\Column(nullable: true)]
    protected ?\DateTimeImmutable $sentAt = null;
    #[ORM\Column(nullable: true)]
    protected ?float $tva = 0;
    #[ORM\Column(nullable: true)]
    protected ?float $amount = null;
    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Currency]
    protected ?string $devise = null;
    #[ORM\ManyToOne(targetEntity: AbstractProspect::class, inversedBy: 'quotes')]
    protected ?AbstractProspect $prospect = null;
    /**
     * @var Collection<int, Service>
     */
    #[ORM\ManyToMany(targetEntity: Service::class)]
    #[ORM\JoinTable(name: 'quote_service')]
    #[ORM\JoinColumn(name: 'quote_id', referencedColumnName: 'id')]
    protected Collection $services;
    /**
     * What is sold, line by line (DocumentLine). With lines, the amount is their sum (DocumentTotalsListener).
     *
     * @var Collection<int, DocumentLine>
     */
    #[ORM\OneToMany(targetEntity: DocumentLine::class, mappedBy: 'document', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC', 'id' => 'ASC'])]
    protected Collection $lines;
    public function __construct()
    {
        $this->services = new ArrayCollection();
        $this->lines = new ArrayCollection();
    }

    /** @return Collection<int, DocumentLine> */
    public function getLines(): Collection
    {
        return $this->lines;
    }

    public function addLine(DocumentLine $line): static
    {
        if (!$this->lines->contains($line)) {
            $this->lines->add($line);
            $line->setDocument($this);
        }

        return $this;
    }

    public function removeLine(DocumentLine $line): static
    {
        $this->lines->removeElement($line);

        return $this;
    }

    /** Sum of the lines before tax, or null when the document has none (its amount was typed in). */
    public function getLinesTotal(): ?float
    {
        if ($this->lines->isEmpty()) {
            return null;
        }

        return round(array_sum($this->lines->map(static fn (DocumentLine $line): float => $line->getTotal())->toArray()), 3);
    }
    /** The reference (DEV-0001, FAC-0001), as shown in admin lists, relation fields and page titles. */
    public function __toString(): string
    {
        return $this->getReference();
    }

    public function getId(): ?Ulid
    {
        return $this->id;
    }

    /** The id in URLs. Only for saved documents (Doctrine sets the id on persist). */
    public function idBase32(): string
    {
        return $this->id?->toBase32() ?? throw new \LogicException('Unsaved document.');
    }

    /** "FAC" for invoices, "DEV" for quotes, "AV" for credit notes. */
    abstract public function getPrefix(): string;

    public function getNumber(): ?int
    {
        return $this->number;
    }

    public function setNumber(?int $number): static
    {
        $this->number = $number;

        return $this;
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

    /**
     * Derived, never stored: draft, sent, then accepted (quote) or paid / overdue (invoice).
     * Translation key: status.<value>.
     */
    abstract public function getStatus(): string;

    /** The number printed on the document. */
    public function getReference(): string
    {
        return $this->number !== null ? sprintf('%s-%04d', $this->getPrefix(), $this->number) : (string) $this->id?->toBase32();
    }

    #[ORM\PrePersist]
    public function assignNumber(PrePersistEventArgs $args): void
    {
        if ($this->number !== null) {
            return;
        }
        $em = $args->getObjectManager();
        $last = (int) $em->createQuery(sprintf('SELECT MAX(d.number) FROM %s d', static::class))->getSingleScalarResult();
        // Documents persisted but not flushed yet already hold a number.
        foreach ($em->getUnitOfWork()->getScheduledEntityInsertions() as $pending) {
            if ($pending instanceof static && $pending !== $this) {
                $last = max($last, (int) $pending->number);
            }
        }
        $this->number = $last + 1;
    }

    public function getTva(): ?float
    {
        return $this->tva;
    }

    public function setTva(?float $tva): static
    {
        $this->tva = $tva;
        return $this;
    }

    public function getAmount(): ?float
    {
        return $this->amount;
    }

    public function setAmount(?float $amount): static
    {
        $this->amount = $amount;
        return $this;
    }

    public function getTaxAmount(): float
    {
        return Money::round(($this->amount ?? 0) * ($this->tva ?? 0), $this->devise);
    }

    /** A fixed tax added after VAT, on invoices (Invoice::$stampDuty). */
    public function getStampDuty(): ?float
    {
        return null;
    }

    /** What the client pays: amount, VAT and stamp duty. */
    public function getTotal(): float
    {
        return Money::round(($this->amount ?? 0) + $this->getTaxAmount() + ($this->getStampDuty() ?? 0), $this->devise);
    }

    public function getDevise(): ?string
    {
        return $this->devise;
    }

    public function defaultCurrency(string $currency): void
    {
        $this->devise = (string) $this->devise !== '' ? $this->devise : $currency;
    }

    public function setDevise(?string $devise): static
    {
        $this->devise = (string) $devise !== '' ? strtoupper((string) $devise) : null;
        return $this;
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

    /**
     * @return Collection<int, Service>
     */
    public function getServices(): Collection
    {
        return $this->services;
    }

    public function addService(Service $service): static
    {
        if (!$this->services->contains($service)) {
            $this->services->add($service);
        }

        return $this;
    }

    public function removeService(Service $service): static
    {
        $this->services->removeElement($service);
        return $this;
    }
}
