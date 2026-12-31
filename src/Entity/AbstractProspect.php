<?php

declare(strict_types=1);

namespace App\Entity;

use App\Entity\traits\UserTraitEntity;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Gedmo\Timestampable\Traits\TimestampableEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\Table(name: 'prospect')]
#[ORM\InheritanceType('SINGLE_TABLE')]
#[ORM\DiscriminatorColumn(name: 'discr', type: 'string')]
#[ORM\DiscriminatorMap(['prospect' => Prospect::class, 'client' => Client::class])]
abstract class AbstractProspect
{
    use TimestampableEntity;
    use UserTraitEntity;
    use HasCustomFields;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $username = null;
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $email = null;
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;
    /**
     * @var Collection<int, Meeting>
     */
    #[ORM\OneToMany(mappedBy: 'prospect', targetEntity: Meeting::class)]
    private Collection $meetings;
    /**
     * @var Collection<int, Service>
     */
    #[ORM\ManyToMany(targetEntity: Service::class, inversedBy: 'prospects')]
    #[ORM\JoinTable(name: 'prospect_service')]
    #[ORM\JoinColumn(name: 'prospect_id', referencedColumnName: 'id')]
    private Collection $services;
    /**
     * @var Collection<int, AbstractQuote>
     */
    #[ORM\OneToMany(mappedBy: 'prospect', targetEntity: AbstractQuote::class)]
    private Collection $quotes;
    /** @var Collection<int, ContactPerson> */
    #[ORM\OneToMany(mappedBy: 'prospect', targetEntity: ContactPerson::class, cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['main' => 'DESC', 'name' => 'ASC'])]
    private Collection $people;
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $address = null;
    /** Tax registration number (matricule fiscal), printed on its quotes and invoices. */
    #[ORM\Column(length: 50, nullable: true)]
    private ?string $taxId = null;
    /** What its documents, reminders and invitations are sent in ('de'); empty: chosen when sending. */
    #[ORM\Column(length: 5, nullable: true)]
    private ?string $language = null;
    #[ORM\Column(length: 40, nullable: true)]
    #[Assert\Length(max: 40)]
    private ?string $phone = null;
    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    private ?string $website = null;
    /** Where they come from, in the company's own words (website, referral, trade fair…); compared in the sales performance. */
    #[ORM\Column(length: 60, nullable: true)]
    #[Assert\Length(max: 60)]
    private ?string $source = null;
    /** Who follows them. */
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?User $owner = null;
    public function __construct()
    {
        $this->meetings = new ArrayCollection();
        $this->services = new ArrayCollection();
        $this->quotes = new ArrayCollection();
        $this->people = new ArrayCollection();
    }

    /** Where documents and reminders go: its own e-mail, else its main contact person's, else the first person's who has one. */
    public function getRecipient(): ?string
    {
        if ((string) $this->email !== '') {
            return $this->email;
        }
        foreach ($this->people as $person) {
            if ((string) $person->getEmail() !== '') {
                return $person->getEmail();
            }
        }

        return null;
    }

    /** @return Collection<int, ContactPerson> */
    public function getPeople(): Collection
    {
        return $this->people;
    }

    public function addPerson(ContactPerson $person): static
    {
        if (!$this->people->contains($person)) {
            $this->people->add($person);
            $person->setProspect($this);
        }

        return $this;
    }

    public function removePerson(ContactPerson $person): static
    {
        $this->people->removeElement($person);

        return $this;
    }

    public function __toString(): string
    {
        return $this->username ?? '';
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTaxId(): ?string
    {
        return $this->taxId;
    }

    public function setTaxId(?string $taxId): static
    {
        $this->taxId = $taxId;

        return $this;
    }

    public function getLanguage(): ?string
    {
        return $this->language;
    }

    public function setLanguage(?string $language): static
    {
        $this->language = $language !== '' ? $language : null;

        return $this;
    }

    public function getPhone(): ?string
    {
        return $this->phone;
    }

    public function setPhone(?string $phone): static
    {
        $this->phone = self::text($phone);

        return $this;
    }

    public function getWebsite(): ?string
    {
        return $this->website;
    }

    public function setWebsite(?string $website): static
    {
        $website = self::text($website);
        // "www.example.com" as people type it, and as other tools export it
        $this->website = $website === null || str_contains($website, '://') ? $website : 'https://' . $website;

        return $this;
    }

    public function getSource(): ?string
    {
        return $this->source;
    }

    public function setSource(?string $source): static
    {
        $this->source = self::text($source);

        return $this;
    }

    public function getOwner(): ?User
    {
        return $this->owner;
    }

    public function setOwner(?User $owner): static
    {
        $this->owner = $owner;

        return $this;
    }

    private static function text(?string $value): ?string
    {
        return $value === null || trim($value) === '' ? null : trim($value);
    }

    public function getUsername(): ?string
    {
        return $this->username;
    }

    public function setUsername(?string $username): static
    {
        $this->username = $username;
        return $this;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(?string $email): static
    {
        $this->email = $email;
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

    /**
     * @return Collection<int, Meeting>
     */
    public function getMeetings(): Collection
    {
        return $this->meetings;
    }

    public function addMeeting(Meeting $meeting): static
    {
        if (!$this->meetings->contains($meeting)) {
            $this->meetings->add($meeting);
            $meeting->setProspect($this);
        }

        return $this;
    }

    public function removeMeeting(Meeting $meeting): static
    {
        if ($this->meetings->removeElement($meeting)) {
            // set the owning side to null (unless already changed)
            if ($meeting->getProspect() === $this) {
                $meeting->setProspect(null);
            }
        }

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

    /**
     * @return Collection<int, AbstractQuote>
     */
    public function getQuotes(): Collection
    {
        return $this->quotes;
    }

    public function addQuote(AbstractQuote $quote): static
    {
        if (!$this->quotes->contains($quote)) {
            $this->quotes->add($quote);
            $quote->setProspect($this);
        }

        return $this;
    }

    public function removeQuote(AbstractQuote $quote): static
    {
        if ($this->quotes->removeElement($quote)) {
            // set the owning side to null (unless already changed)
            if ($quote->getProspect() === $this) {
                $quote->setProspect(null);
            }
        }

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
}
