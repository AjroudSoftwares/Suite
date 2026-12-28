<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Mcp\Record;

use AjroudSoftwares\AdminBundle\Block\BlockType;
use AjroudSoftwares\AdminBundle\Config\Action;
use AjroudSoftwares\AdminBundle\Field\Field;
use AjroudSoftwares\AdminBundle\Field\FieldType;
use AjroudSoftwares\AdminBundle\Form\TranslationFields;
use AjroudSoftwares\AdminBundle\Mcp\AccessLevel;
use AjroudSoftwares\AdminBundle\Mcp\Server\ToolGate;
use AjroudSoftwares\AdminBundle\Resource\AdminResource;
use AjroudSoftwares\AdminBundle\Resource\ResourceMetadata;
use AjroudSoftwares\AdminBundle\Resource\ResourceRegistry;
use AjroudSoftwares\AdminBundle\Twig\LabelTranslator;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * Which fields of an admin AI apps see and set, and their JSON Schema.
 *
 * @internal
 */
final readonly class RecordFields
{
    public function __construct(
        private ResourceRegistry $registry,
        private ToolGate $gate,
        private AuthorizationCheckerInterface $authorization,
        private LabelTranslator $labels,
        private TranslationFields $translations,
    ) {
    }

    public function isReadable(AdminResource $resource, Field $field): bool
    {
        if ($field->type === FieldType::Children || $resource->config->agents()->isHidden($field->name) || self::isPassword($field)) {
            return false;
        }
        $target = $this->target($field);

        return $target === null || $this->opens($target);
    }

    /** Why AI apps cannot set a field, in words for the AI; null when they can. */
    public function refusal(AdminResource $resource, Field $field, bool $creating): ?string
    {
        $target = $this->target($field);

        return match (true) {
            $resource->config->agents()->isProtected($field->name) => 'only a person can set it, in the admin',
            $resource->config->agents()->isHidden($field->name), $field->getFormType() === null, self::isPassword($field), !$field->isOnForm($creating) => 'it is not in this form',
            $field->type === FieldType::Image => 'files are uploaded in the admin only',
            $target !== null && !$this->opens($target) => \sprintf('the "%s" records it refers to are not open to AI apps', $target->name),
            default => null,
        };
    }

    /** @return array<string, array<string, mixed>> JSON Schema of the fields AI apps can set, by name */
    public function schema(AdminResource $resource, bool $creating): array
    {
        $schema = [];
        foreach ($resource->formFields() as $field) {
            if ($this->refusal($resource, $field, $creating) === null) {
                $schema[$field->name] = $this->fieldSchema($resource, $field);
            }
        }

        return $schema;
    }

    /** The admin of the records a relation refers to; for an abstract parent, the first admin of a subclass. */
    public function target(Field $field): ?ResourceMetadata
    {
        $entity = $field->type === FieldType::Relation ? $field->getTargetEntity() : null;

        return $entity === null ? null : $this->registry->forEntity($entity)
            ?? array_find($this->registry->all(), static fn (ResourceMetadata $m): bool => is_a($m->entity, $entity, true));
    }

    /** @return list<string> languages of the translatable fields; the first is the one of the record's own columns */
    public function locales(): array
    {
        return [$this->translations->defaultLocale(), ...$this->translations->otherLocales()];
    }

    /** A percentage kept as a fraction (0.19) is typed as 19 in the form. */
    public static function isFraction(Field $field): bool
    {
        return $field->type === FieldType::Percent && ($field->getFormOptions()['type'] ?? 'fractional') === 'fractional';
    }

    private function opens(ResourceMetadata $target): bool
    {
        return $this->gate->level($target->name)->includes(AccessLevel::Read) && $this->authorization->isGranted($target->attribute(Action::Index));
    }

    private static function isPassword(Field $field): bool
    {
        return is_a((string) $field->getFormType(), PasswordType::class, true);
    }

    /** @return array<string, mixed> */
    private function fieldSchema(AdminResource $resource, Field $field): array
    {
        $schema = $this->valueSchema($field);
        $about = [$this->labels->field($resource, $field), $field->getHelp() !== null ? $this->labels->text($field->getHelp()) : null, $schema['description'] ?? null, $field->isRequired() ? 'Cannot be empty.' : null];
        if ($field->isTranslatable()) {
            $locales = $this->locales();
            $names = [];
            foreach ($locales as $locale) {
                $names[] = \sprintf('%s (%s)', $locale, \Locale::getDisplayName($locale, 'en') ?: $locale);
            }
            $about[] = \sprintf('One text per language: %s. Send only the languages you write; never put a text under another language.', implode(', ', $names));
            $schema = ['type' => 'object', 'properties' => array_fill_keys($locales, ['type' => ['string', 'null']]), 'additionalProperties' => false];
        } elseif (!$field->isRequired() && isset($schema['type'])) {
            $schema['type'] = [...(array) $schema['type'], 'null'];
        }

        $sentences = [];
        foreach ($about as $sentence) {
            if (\is_string($sentence) && $sentence !== '') {
                $sentences[] = rtrim($sentence, '. ') . '.';
            }
        }

        return ['description' => implode(' ', $sentences)] + $schema;
    }

    /** @return array<string, mixed> */
    private function valueSchema(Field $field): array
    {
        $text = static fn (string $description): array => ['type' => 'string', 'description' => $description];

        return match ($field->type) {
            FieldType::RichText => $text('HTML: p, br, h2 to h4, strong, em, u, s, code, pre, blockquote, hr, ul, ol, li, a, img; the rest is removed'),
            FieldType::Blocks => $text(self::blocks($field)),
            FieldType::Integer => ['type' => 'integer'],
            FieldType::Number, FieldType::Money => ['type' => 'number'],
            FieldType::Percent => ['type' => 'number', 'description' => self::isFraction($field) ? 'A fraction: 0.19 is 19 %' : 'A percentage: 19 is 19 %'],
            FieldType::Boolean => ['type' => 'boolean'],
            FieldType::Date => $text('A date: 2026-12-31'),
            FieldType::DateTime => $text(\sprintf('A date and time: 2026-12-31T14:30 (%s time)', date_default_timezone_get())),
            FieldType::List => ['type' => 'array', 'items' => ['type' => 'string']],
            FieldType::Choice => $this->choiceSchema($field),
            FieldType::Relation => $this->relationSchema($field),
            FieldType::Email => $text('An email address'),
            FieldType::Url => $text('A web address'),
            default => ['type' => 'string'],
        };
    }

    private static function blocks(Field $field): string
    {
        $types = [];
        $blocks = $field->getFormOptions()['blocks'] ?? null;
        foreach (\is_array($blocks) ? $blocks : [] as $type) {
            if ($type instanceof BlockType) {
                $names = array_map(static fn (string $name, string|array $kind): string => $name . (\is_array($kind) ? ' (' . implode(' or ', array_keys($kind)) . ')' : ($kind === BlockType::RICH_TEXT ? ' (HTML)' : '')), array_keys($type->fields), $type->fields);
                $types[] = $type->name . ': ' . implode(', ', $names);
            }
        }

        return 'Content blocks, as the text of a JSON list: [{"type": "...", ...}]. Types and their fields: ' . implode('; ', $types);
    }

    /** @return array<string, mixed> */
    private function choiceSchema(Field $field): array
    {
        $choices = $field->getChoices();
        $labels = [];
        if (\is_string($choices)) {
            foreach ($choices::cases() as $case) {
                $labels[(string) $case->value] = $this->labels->enum($case);
            }
        } else {
            $labels = array_map($this->labels->text(...), $choices ?? []);
        }
        if ($labels === [] || \count($labels) > 100) {
            return ['type' => 'string'];
        }
        $values = array_map(strval(...), array_keys($labels));
        $about = implode(', ', array_map(static fn (string $value, string $label): string => $value . ' (' . $label . ')', $values, $labels));

        // Not an "enum": an empty choice would need null in it, and the form checks the value with a clear message.
        return ($field->getFormOptions()['multiple'] ?? false) === true
            ? ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Among: ' . $about]
            : ['type' => 'string', 'description' => 'One of: ' . $about];
    }

    /** @return array<string, mixed> */
    private function relationSchema(Field $field): array
    {
        $target = $this->target($field);
        $find = $target !== null ? \sprintf(' (find it with %s)', AdminTools::toolName($target->name, 'list')) : '';

        return $field->isMultiple()
            ? ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Ids of the records' . $find . '; the list replaces the current one']
            : ['type' => 'string', 'description' => 'Id of the record' . $find];
    }
}
