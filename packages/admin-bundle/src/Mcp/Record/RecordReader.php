<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Mcp\Record;

use AjroudSoftwares\AdminBundle\Config\Action;
use AjroudSoftwares\AdminBundle\Datagrid\ListQuery;
use AjroudSoftwares\AdminBundle\Field\Field;
use AjroudSoftwares\AdminBundle\Field\FieldType;
use AjroudSoftwares\AdminBundle\Field\Page;
use AjroudSoftwares\AdminBundle\Form\TranslationFields;
use AjroudSoftwares\AdminBundle\Resource\AdminResource;
use AjroudSoftwares\AdminBundle\Twig\ValueFormatter;
use AjroudSoftwares\AdminBundle\Upload\FileStorage;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * Records as AI apps read them: raw values, dates in ISO 8601, relations as {id, label}, one text per language.
 *
 * @internal
 */
final readonly class RecordReader
{
    public function __construct(
        private RecordFields $fields,
        private ListQuery $lists,
        private TranslationFields $translations,
        private ValueFormatter $formatter,
        private FileStorage $storage,
        private PropertyAccessorInterface $properties,
        private UrlGeneratorInterface $urls,
        private AuthorizationCheckerInterface $authorization,
    ) {
    }

    /** @return array<string, mixed> one line of a list: the list page's fields, texts in the main language only */
    public function summary(AdminResource $resource, object $record): array
    {
        return $this->header($resource, $record) + ['values' => $this->values($resource, $record, $resource->indexFields(), null)];
    }

    /** @return array<string, mixed> */
    public function read(AdminResource $resource, object $record): array
    {
        $fields = array_values(array_filter($resource->fields, static fn (Field $f): bool => $f->isOn(Page::Index) || $f->isOn(Page::Detail) || $f->isOn(Page::Form)));

        return $this->header($resource, $record) + ['values' => $this->values($resource, $record, $fields, $this->translations->load($record))];
    }

    /** @return array{id: string, label: string, admin_url?: string} */
    private function header(AdminResource $resource, object $record): array
    {
        $id = $this->lists->identifierValue($resource, $record);
        $action = array_find([Action::Edit, Action::Detail], fn (Action $a): bool => $this->authorization->isGranted($resource->metadata->attribute($a)));

        return ['id' => $id, 'label' => $this->formatter->record($record)]
            + ($action !== null ? ['admin_url' => $this->urls->generate($resource->metadata->routeName($action), ['id' => $id], UrlGeneratorInterface::ABSOLUTE_URL)] : []);
    }

    /**
     * @param list<Field>                                 $fields
     * @param array<string, array<string, ?string>>|null $translations null: the main language only
     *
     * @return array<string, mixed>
     */
    private function values(AdminResource $resource, object $record, array $fields, ?array $translations): array
    {
        $values = [];
        foreach ($fields as $field) {
            if ($field->type === FieldType::Id || !$this->fields->isReadable($resource, $field) || !$this->properties->isReadable($record, $field->getPath())) {
                continue;
            }
            $value = $this->value($field, $this->properties->getValue($record, $field->getPath()));
            if ($field->isTranslatable()) {
                $locales = $this->fields->locales();
                $value = [$locales[0] => $value];
                foreach ($translations !== null ? \array_slice($locales, 1) : [] as $locale) {
                    $value[$locale] = $translations[$locale][$field->name] ?? null;
                }
            }
            $values[$field->name] = $value;
        }

        return $values;
    }

    private function value(Field $field, mixed $value): mixed
    {
        return match (true) {
            $field->type === FieldType::Relation => $this->related($field, $value),
            $field->type === FieldType::Image => \is_string($value) && $value !== '' ? $this->storage->url($value) : null,
            $value instanceof \DateTimeInterface => $value->format($field->type === FieldType::Date ? 'Y-m-d' : 'Y-m-d\TH:i:s'),
            is_iterable($value) => array_map($this->scalar(...), array_values([...$value])),
            default => $this->scalar($value),
        };
    }

    private function scalar(mixed $value): mixed
    {
        return match (true) {
            $value instanceof \BackedEnum => $value->value,
            $value instanceof \UnitEnum => $value->name,
            $value instanceof \Stringable => (string) $value,
            \is_scalar($value) => $value,
            default => null,
        };
    }

    /** @return array{id: string, label: string}|list<array{id: string, label: string}>|null */
    private function related(Field $field, mixed $value): ?array
    {
        $label = function (object $record): array {
            $values = $this->lists->identifierOf($record);

            return ['id' => $values, 'label' => $this->formatter->record($record)];
        };
        if (is_iterable($value)) {
            return array_map($label, array_values(array_filter([...$value], \is_object(...))));
        }

        return \is_object($value) ? $label($value) : null;
    }
}
