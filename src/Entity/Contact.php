<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\ContactRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Doctrine\ORM\Mapping\DiscriminatorColumn;
use Doctrine\ORM\Mapping\DiscriminatorMap;
use Doctrine\ORM\Mapping\InheritanceType;
use Gedmo\Timestampable\Traits\TimestampableEntity;
use Symfony\Component\Validator\Constraints\Email;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

#[ORM\Entity(repositoryClass: ContactRepository::class)]
#[ORM\Table(name: '`contact`')]
#[InheritanceType('SINGLE_TABLE')]
#[DiscriminatorColumn(name: 'discr', type: 'string')]
#[DiscriminatorMap(['contact' => Contact::class, 'meeting' => Meeting::class])]
class Contact
{
    use TimestampableEntity;
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;
    #[NotBlank]
    #[Length(max: 255)]
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $name = null;
    #[NotBlank]
    #[Email]
    #[Length(max: 255)]
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $email = null;
    #[NotBlank]
    #[Length(max: 255)]
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $subject = null;
    #[Length(max: 20000)]
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $message = null;
    #[ORM\Column(length: 20, nullable: true, enumType: LeadBudget::class)]
    private ?LeadBudget $budget = null;
    #[ORM\Column(length: 20, nullable: true, enumType: LeadTimeline::class)]
    private ?LeadTimeline $timeline = null;
    /** @var array<string, string>|null where the visitor came from: source, medium, campaign, referrer, landing */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $attribution = null;
    public function __serialize(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'subject' => $this->subject,
            'message' => $this->message,
        ];
    }

    public function __toString(): string
    {
        return $this->name ?? '';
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

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(?string $email): static
    {
        $this->email = $email;
        return $this;
    }

    public function getSubject(): ?string
    {
        return $this->subject;
    }

    public function setSubject(?string $subject): static
    {
        $this->subject = $subject;
        return $this;
    }

    public function getMessage(): ?string
    {
        return $this->message;
    }

    public function setMessage(?string $message): static
    {
        $this->message = $message;
        return $this;
    }

    public function getBudget(): ?LeadBudget
    {
        return $this->budget;
    }

    public function setBudget(?LeadBudget $budget): static
    {
        $this->budget = $budget;

        return $this;
    }

    public function getTimeline(): ?LeadTimeline
    {
        return $this->timeline;
    }

    public function setTimeline(?LeadTimeline $timeline): static
    {
        $this->timeline = $timeline;

        return $this;
    }

    /** @return array<string, string> */
    public function getAttribution(): array
    {
        return $this->attribution ?? [];
    }

    /** @param array<string, string>|null $attribution */
    public function setAttribution(?array $attribution): static
    {
        $this->attribution = $attribution ?: null;

        return $this;
    }

    /** One line for the admin and the owner email, e.g. "google / cpc / launch · from linkedin.com · on /fr/services". */
    public function getAttributionText(): string
    {
        $a = $this->getAttribution();
        $parts = array_filter([
            implode(' / ', array_filter([$a['source'] ?? null, $a['medium'] ?? null, $a['campaign'] ?? null])),
            isset($a['referrer']) ? 'from ' . $a['referrer'] : null,
            isset($a['landing']) ? 'on ' . $a['landing'] : null,
        ]);

        return implode(' · ', $parts);
    }
}
