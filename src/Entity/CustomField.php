<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * An extra field defined in Paramètres → Custom fields (docs/13-business-next-plan.md step 27): its values live in the
 * records' own custom_fields column (HasCustomFields), keyed by $name, so they follow the record into the data API,
 * the export and CSV import/export. The name and type are set once: changing them would orphan the values.
 */
#[ORM\Entity]
#[ORM\Table(name: 'custom_field')]
#[ORM\UniqueConstraint(name: 'uniq_custom_field', columns: ['resource', 'name'])]
#[UniqueEntity(fields: ['resource', 'name'], errorPath: 'name')]
class CustomField implements \Stringable
{
    /** Records that can have custom fields, by data API name (clients and prospects share theirs). */
    public const array RESOURCES = ['prospect' => AbstractProspect::class, 'product' => Product::class, 'deal' => Deal::class, 'supplier' => Supplier::class];
    public const array TYPES = ['text', 'number', 'date', 'boolean', 'choice'];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 20)]
    #[Assert\Choice(choices: ['prospect', 'product', 'deal', 'supplier'])]
    private string $resource = 'prospect';

    #[ORM\Column(length: 40)]
    #[Assert\NotBlank]
    #[Assert\Regex(pattern: '/^[a-z][a-z0-9_]*$/')]
    #[Assert\Length(max: 40)]
    private string $name = '';

    #[ORM\Column(length: 80)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 80)]
    private string $label = '';

    #[ORM\Column(length: 10)]
    #[Assert\Choice(choices: self::TYPES)]
    private string $type = 'text';

    /** One choice per line, for the choice type. */
    #[ORM\Column(type: 'text', nullable: true)]
    #[Assert\Length(max: 5000)]
    private ?string $choices = null;

    #[ORM\Column(options: ['default' => false])]
    private bool $inList = false;

    #[ORM\Column(options: ['default' => 0])]
    #[Assert\Range(min: 0, max: 1000)]
    private int $position = 0;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getResource(): string
    {
        return $this->resource;
    }

    public function setResource(string $resource): static
    {
        $this->resource = $resource;

        return $this;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(?string $name): static
    {
        $this->name = trim((string) $name);

        return $this;
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function setLabel(?string $label): static
    {
        $this->label = trim((string) $label);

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

    public function getChoices(): ?string
    {
        return $this->choices;
    }

    public function setChoices(?string $choices): static
    {
        $this->choices = $choices === null || trim($choices) === '' ? null : $choices;

        return $this;
    }

    /** @return list<string> the choices, one per line, blanks and repeats left out */
    public function getChoiceList(): array
    {
        return array_values(array_unique(array_filter(array_map(trim(...), preg_split('/\R/', (string) $this->choices) ?: []), static fn (string $choice): bool => $choice !== '')));
    }

    public function isInList(): bool
    {
        return $this->inList;
    }

    public function setInList(bool $inList): static
    {
        $this->inList = $inList;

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

    #[Assert\Callback]
    public function validateChoices(ExecutionContextInterface $context): void
    {
        if ($this->type === 'choice' && $this->getChoiceList() === []) {
            $context->buildViolation('This value should not be blank.')->atPath('choices')->addViolation();
        }
    }

    public function __toString(): string
    {
        return $this->label;
    }
}
