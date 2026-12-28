<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Export;

use AjroudSoftwares\AdminBundle\Block\Blocks;
use AjroudSoftwares\AdminBundle\Datagrid\ListQuery;
use AjroudSoftwares\AdminBundle\Field\Field;
use AjroudSoftwares\AdminBundle\Field\FieldType;
use AjroudSoftwares\AdminBundle\Resource\AdminResource;
use AjroudSoftwares\AdminBundle\Twig\LabelTranslator;
use AjroudSoftwares\AdminBundle\Twig\ValueFormatter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Exports the list as the user sees it (search, filters, sort; every page) to CSV: the list's columns, values as
 * text (dates in ISO format, choices and relations by their labels). UTF-8 with a BOM, so spreadsheets read accents.
 *
 * @internal
 */
final readonly class CsvExporter
{
    public const int LIMIT = 10000;

    public function __construct(
        private ListQuery $lists,
        private LabelTranslator $labels,
        private ValueFormatter $formatter,
        private PropertyAccessorInterface $properties,
        private TranslatorInterface $translator,
    ) {
    }

    public function export(AdminResource $resource, Request $request): StreamedResponse
    {
        $fields = $resource->indexFields();
        $records = $this->lists->all($resource, $request, self::LIMIT);

        $response = new StreamedResponse(function () use ($resource, $fields, $records): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fwrite($out, "\u{FEFF}");
            fputcsv($out, array_map(fn (Field $field): string => $this->labels->field($resource, $field), $fields), escape: '');
            foreach ($records as $record) {
                fputcsv($out, array_map(fn (Field $field): string => $this->text($record, $field), $fields), escape: '');
            }
            fclose($out);
        });
        $response->headers->set('Content-Type', 'text/csv; charset=UTF-8');
        $response->headers->set('Content-Disposition', \sprintf('attachment; filename="%s-%s.csv"', $resource->name(), date('Y-m-d')));

        return $response;
    }

    /** A field of a record as text: dates in ISO format, choices and relations by their labels, rich text without tags. */
    public function text(object $record, Field $field): string
    {
        $value = $this->properties->isReadable($record, $field->getPath()) ? $this->properties->getValue($record, $field->getPath()) : null;

        return match (true) {
            $value === null => '',
            $value instanceof \DateTimeInterface => $value->format($field->type === FieldType::Date ? 'Y-m-d' : 'Y-m-d H:i'),
            $field->type === FieldType::Boolean => $this->translator->trans($value ? 'crud.yes' : 'crud.no', [], 'AjroudAdmin'),
            $field->type === FieldType::Choice => $this->formatter->choice($field, $value),
            is_iterable($value) => implode(', ', array_map(fn (mixed $item): string => \is_object($item) ? $this->formatter->record($item) : (\is_scalar($item) ? (string) $item : ''), [...$value])),
            \is_object($value) => $this->formatter->record($value),
            $field->type === FieldType::Blocks => Blocks::plainText(\is_string($value) ? $value : null),
            \is_scalar($value) => \in_array($field->type, [FieldType::RichText, FieldType::Textarea], true) ? trim(strip_tags((string) $value)) : (string) $value,
            default => '',
        };
    }
}
