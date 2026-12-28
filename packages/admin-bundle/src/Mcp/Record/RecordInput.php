<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Mcp\Record;

use AjroudSoftwares\AdminBundle\Datagrid\ListQuery;
use AjroudSoftwares\AdminBundle\Field\Field;
use AjroudSoftwares\AdminBundle\Field\FieldType;
use AjroudSoftwares\AdminBundle\Form\TranslationFields;
use AjroudSoftwares\AdminBundle\Mcp\ToolError;
use AjroudSoftwares\AdminBundle\Resource\AdminResource;
use AjroudSoftwares\AdminBundle\Resource\ResourceRegistry;

/**
 * Turns the values an AI app sends into what the admin's form receives from a browser. The form then does the rest:
 * types, validation, HTML cleaning.
 *
 * @internal
 */
final readonly class RecordInput
{
    public function __construct(private RecordFields $fields, private ListQuery $lists, private ResourceRegistry $registry)
    {
    }

    /**
     * @param array<mixed> $values
     *
     * @return array<string, mixed> by form input
     *
     * @throws ToolError with every problem at once
     */
    public function toForm(AdminResource $resource, array $values, bool $creating): array
    {
        $inputs = [];
        $errors = [];
        foreach ($values as $name => $value) {
            $field = \is_string($name) ? $resource->field($name) : null;
            $refusal = $field !== null ? $this->fields->refusal($resource, $field, $creating) : 'there is no such field';
            if ($field === null || $refusal !== null) {
                $errors[$name] = $refusal;
                continue;
            }
            try {
                foreach ($field->isTranslatable() ? $this->translated($field, $value) : [$name => $this->input($field, $value)] as $input => $converted) {
                    $inputs[$input] = $converted;
                }
            } catch (\UnexpectedValueException $e) {
                $errors[$name] = $e->getMessage();
            }
        }
        if ($errors !== []) {
            throw new ToolError('Nothing was saved. Correct these fields and call again.', ['fields' => $errors, 'fields_you_can_set' => array_keys($this->fields->schema($resource, $creating))]);
        }
        if ($inputs === []) {
            throw new ToolError('"values" is empty: send at least one field.', ['fields_you_can_set' => array_keys($this->fields->schema($resource, $creating))]);
        }

        return $inputs;
    }

    /**
     * The inputs of an earlier change AI apps may still set today.
     *
     * @param array<string, mixed> $inputs
     *
     * @return array<string, mixed>
     */
    public function stillAllowed(AdminResource $resource, array $inputs): array
    {
        $allowed = $this->fields->schema($resource, false);

        return array_filter($inputs, static fn (string $input): bool => isset($allowed[explode(TranslationFields::SEPARATOR, $input)[0]]), \ARRAY_FILTER_USE_KEY);
    }

    /** The name of a form input, as the AI knows it: "title__ar" is "title.ar". */
    public static function nameOf(string $input): string
    {
        return str_replace(TranslationFields::SEPARATOR, '.', $input);
    }

    /** @return array<string, ?string> */
    private function translated(Field $field, mixed $value): array
    {
        $locales = $this->fields->locales();
        $example = \sprintf('it has one text per language: send {"%s": "…"} (languages: %s)', $locales[0], implode(', ', $locales));
        if (!\is_array($value) || $value === []) {
            throw new \UnexpectedValueException($example);
        }
        $inputs = [];
        foreach ($value as $locale => $text) {
            if (!\in_array($locale, $locales, true) || !(\is_string($text) || $text === null)) {
                throw new \UnexpectedValueException($example);
            }
            $inputs[$locale === $locales[0] ? $field->name : $field->name . TranslationFields::SEPARATOR . $locale] = $text;
        }

        return $inputs;
    }

    private function input(Field $field, mixed $value): mixed
    {
        if ($value === null || $value === '') {
            return null;
        }

        return match ($field->type) {
            FieldType::Boolean => \is_bool($value) ? ($value ? '1' : null) : throw new \UnexpectedValueException('send true or false'),
            FieldType::Integer, FieldType::Number, FieldType::Money => is_numeric($value) ? (string) $value : throw new \UnexpectedValueException('send a number'),
            FieldType::Percent => is_numeric($value) ? (string) (RecordFields::isFraction($field) ? round((float) $value * 100, 6) : $value) : throw new \UnexpectedValueException('send a number'),
            FieldType::Date => self::date($value, 'Y-m-d', 'send a date like 2026-12-31'),
            FieldType::DateTime => self::date($value, 'Y-m-d\TH:i:s', 'send a date and time like 2026-12-31T14:30'),
            FieldType::List => implode("\n", array_map(static fn (string $line): string => (string) preg_replace('/\R/u', ' ', $line), self::strings($value))),
            FieldType::Relation => $this->relation($field, $value),
            FieldType::Choice => \is_array($value) ? self::strings($value) : self::string($value),
            default => $this->custom($field, $value),
        };
    }

    /** Text; a field with its own form type may take a list or an object. */
    private function custom(Field $field, mixed $value): mixed
    {
        return \is_array($value) && $field->getFormType() !== $field->type->formType() ? $value : self::string($value);
    }

    /** @return string|list<string> */
    private function relation(Field $field, mixed $value): string|array
    {
        $ids = [];
        foreach ($field->isMultiple() ? (\is_array($value) && array_is_list($value) ? $value : throw new \UnexpectedValueException('send a list of ids')) : [$value] as $id) {
            $id = self::string(\is_array($id) ? $id['id'] ?? null : $id); // {id, label}, as it was read, works too
            $target = $this->fields->target($field);
            // Within the scope of the target's admin: an id outside of it is unknown, whatever the form would say.
            if ($target !== null && $this->lists->find($this->registry->get($target->name), $id) === null) {
                throw new \UnexpectedValueException(\sprintf('no "%s" record has the id "%s"', $target->name, mb_substr($id, 0, 64)));
            }
            $ids[] = $id;
        }

        return $field->isMultiple() ? $ids : $ids[0];
    }

    private static function date(mixed $value, string $format, string $expected): string
    {
        $value = self::string($value);
        if (preg_match('/^\d{4}-\d{2}-\d{2}([T ]\d{2}:\d{2}(:\d{2}(\.\d+)?)?(Z|[+-]\d{2}:?\d{2})?)?$/D', $value) !== 1) {
            throw new \UnexpectedValueException($expected);
        }
        try {
            $date = new \DateTimeImmutable($value);
        } catch (\Exception) {
            throw new \UnexpectedValueException($expected);
        }
        if (!str_starts_with($value, $date->format('Y-m-d'))) { // 2026-02-31
            throw new \UnexpectedValueException($expected);
        }

        return $date->setTimezone(new \DateTimeZone(date_default_timezone_get()))->format($format);
    }

    private static function string(mixed $value): string
    {
        return \is_string($value) || \is_int($value) || \is_float($value) ? (string) $value : throw new \UnexpectedValueException('send a text');
    }

    /** @return list<string> */
    private static function strings(mixed $value): array
    {
        return \is_array($value) && array_is_list($value) ? array_map(self::string(...), $value) : throw new \UnexpectedValueException('send a list of texts');
    }
}
