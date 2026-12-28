<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Field;

use AjroudSoftwares\AdminBundle\Block\BlockType;
use Doctrine\ORM\Mapping\ClassMetadata;

/**
 * The field list an admin fills in Admin::fields(). Fields appear in the order they are added.
 * A field added without a type gets one guessed from Doctrine metadata.
 */
final class Fields
{
    /** @var array<string, Field> */
    private array $fields = [];

    /**
     * @param ClassMetadata<object> $metadata
     * @param list<string>          $translatable fields the translation adapter reports as translatable
     */
    public function __construct(
        private readonly ClassMetadata $metadata,
        private readonly FieldGuesser $guesser,
        private readonly array $translatable = [],
    ) {
    }

    /** Adds a field; its type is guessed from the entity mapping when not given. */
    public function add(string $name, ?FieldType $type = null): Field
    {
        $field = $this->guesser->guess($this->metadata, $name, $type)
            ?? throw new \InvalidArgumentException(\sprintf('Cannot guess a type for "%s": pass one, e.g. $fields->add(\'%1$s\', FieldType::Text).', $name));

        return $this->fields[$name] = $field->translatable(\in_array($name, $this->translatable, true));
    }

    /** Adds every guessed field that was not declared yet (identifier, columns, owning-side relations). */
    public function guess(): self
    {
        foreach ($this->guesser->all($this->metadata) as $field) {
            $this->fields[$field->name] ??= $field->translatable(\in_array($field->name, $this->translatable, true));
        }

        return $this;
    }

    /** Removes a field (typically after guess()). */
    public function remove(string $name): self
    {
        unset($this->fields[$name]);

        return $this;
    }

    /** A field declared earlier, to change its options (typically from an admin extension), or null. */
    public function get(string $name): ?Field
    {
        return $this->fields[$name] ?? null;
    }

    public function id(string $name = 'id'): Field
    {
        return $this->add($name, FieldType::Id);
    }

    public function text(string $name): Field
    {
        return $this->add($name, FieldType::Text);
    }

    public function textarea(string $name): Field
    {
        return $this->add($name, FieldType::Textarea);
    }

    public function richText(string $name): Field
    {
        return $this->add($name, FieldType::RichText);
    }

    /**
     * Content blocks, kept as JSON in a text column. Built-in types by default: text, quote, callout, reference.
     *
     * @param list<BlockType>|null $types
     */
    public function blocks(string $name, ?array $types = null): Field
    {
        return $this->add($name, FieldType::Blocks)->form(options: ['blocks' => $types ?? BlockType::builtIn()]);
    }

    public function email(string $name): Field
    {
        return $this->add($name, FieldType::Email);
    }

    public function url(string $name): Field
    {
        return $this->add($name, FieldType::Url);
    }

    public function integer(string $name): Field
    {
        return $this->add($name, FieldType::Integer);
    }

    public function number(string $name): Field
    {
        return $this->add($name, FieldType::Number);
    }

    /**
     * @param string|null $currency      fixed ISO code ("EUR")
     * @param string|null $currencyField property of the record holding the code
     */
    public function money(string $name, ?string $currency = null, ?string $currencyField = null): Field
    {
        return $this->add($name, FieldType::Money)->currency($currency, $currencyField);
    }

    public function percent(string $name): Field
    {
        return $this->add($name, FieldType::Percent);
    }

    public function boolean(string $name): Field
    {
        return $this->add($name, FieldType::Boolean);
    }

    /** @param array<string, string>|class-string<\BackedEnum> $choices value => label, or a backed enum */
    public function choice(string $name, array|string $choices): Field
    {
        return $this->add($name, FieldType::Choice)->choices($choices);
    }

    public function date(string $name): Field
    {
        return $this->add($name, FieldType::Date);
    }

    public function dateTime(string $name): Field
    {
        return $this->add($name, FieldType::DateTime);
    }

    public function list(string $name): Field
    {
        return $this->add($name, FieldType::List);
    }

    /** @param string|null $folder upload folder (default: the admin's name) */
    public function image(string $name, ?string $folder = null): Field
    {
        $field = $this->add($name, FieldType::Image)->searchable(false);

        return $folder !== null ? $field->folder($folder) : $field;
    }

    /** The records pointing to this one (an inverse one-to-many), managed from the detail page through their admin. */
    public function children(string $name): Field
    {
        return $this->add($name, FieldType::Children)->searchable(false);
    }

    public function relation(string $name): Field
    {
        return $this->add($name, FieldType::Relation);
    }

    /**
     * @internal the locked list, once Admin::fields() has run
     *
     * @return list<Field>
     */
    public function lock(): array
    {
        foreach ($this->fields as $field) {
            $field->lock();
        }

        return array_values($this->fields);
    }
}
