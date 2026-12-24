<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Export;

use AjroudSoftwares\AdminBundle\Datagrid\ListQuery;
use AjroudSoftwares\AdminBundle\Field\Field;
use AjroudSoftwares\AdminBundle\Field\FieldType;
use AjroudSoftwares\AdminBundle\Resource\AdminResource;
use AjroudSoftwares\AdminBundle\Resource\ResourceRegistry;
use AjroudSoftwares\AdminBundle\Twig\LabelTranslator;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;

/**
 * Exports the records of an admin as export settings describe them (columns, including fields of related records;
 * format: CSV, Excel or JSON, and its options; period), optionally narrowed by the list's search and filters. A column of a `children`
 * field ("lines.description") exports one row per child (an invoice line by line, its own columns repeated). Used by
 * the export page
 * and usable from your own code (a command, a scheduled job): export($admin, $settings, $listQuery).
 */
final readonly class ProfileExporter
{
    private const array NUMBERS = [FieldType::Integer, FieldType::Number, FieldType::Money, FieldType::Percent];

    public function __construct(
        private ResourceRegistry $registry,
        private ListQuery $lists,
        private LabelTranslator $labels,
        private CsvExporter $text,
        private PropertyAccessorInterface $properties,
    ) {
    }

    /**
     * Exports an admin's records to a file.
     *
     * @param array<mixed>         $settings ExportSettings as an array (a saved export profile)
     * @param array<string, mixed> $query    the list's query parameters (q, filter, sort), to export what a list shows
     * @param \Closure|null        $refine   adds conditions to the query: fn (QueryBuilder $builder, string $alias)
     *                                       (only the records changed since a date, for incremental exports)
     */
    public function export(string $admin, array $settings, array $query = [], ?\Closure $refine = null): ExportFile
    {
        $resource = $this->registry->get($admin);
        $export = ExportSettings::fromArray($settings);
        if ($export->columns === []) {
            $export = ExportSettings::fromArray(['columns' => $this->defaultColumns($resource)] + $settings);
        }
        $rows = $this->rows($resource, $export, $query, nativeDates: $export->format === 'xlsx', refine: $refine);
        $filename = \sprintf('%s-%s.%s', $resource->name(), date('Y-m-d'), $export->format);
        if ($export->format === 'json') {
            $titles = $this->titles($resource, $export);
            $items = array_map(static fn (array $row): array => array_combine($titles, $row), $rows);

            return new ExportFile(json_encode($items, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR), $filename, 'application/json; charset=UTF-8', \count($rows));
        }

        if ($export->format === 'xlsx') {
            $content = XlsxWriter::write($export->header ? [$this->titles($resource, $export), ...$rows] : $rows, $export->header, XlsxWriter::DATE_FORMATS[$export->dateFormat] ?? 'yyyy-mm-dd', $this->labels->resource($resource->metadata));

            return new ExportFile($content, $filename, XlsxWriter::MIME_TYPE, \count($rows));
        }

        return new ExportFile($this->csv($resource, $export, $rows), $filename, 'text/csv; charset=' . $export->encoding, \count($rows));
    }

    /** @return array<string, string> columns that can be exported: path => label ("Client › Email" for a related field) */
    public function columns(AdminResource $resource): array
    {
        $columns = [];
        foreach ($resource->fields as $field) {
            $columns[$field->name] ??= $this->labels->field($resource, $field);
        }
        foreach ($resource->fields as $field) {
            $target = ($field->type === FieldType::Relation && !$field->isMultiple()) || $field->type === FieldType::Children ? $this->target($field) : null;
            if ($target === null) {
                continue;
            }
            foreach ($target->fields as $sub) {
                if (!\in_array($sub->type, [FieldType::Relation, FieldType::Children], true)) {
                    $columns[$field->name . '.' . $sub->name] ??= $columns[$field->name] . ' › ' . $this->labels->field($target, $sub);
                }
            }
        }

        return $columns;
    }

    /** @return array<string, string> date fields a period can apply to: name => label */
    public function dateFields(AdminResource $resource): array
    {
        $fields = [];
        foreach ($resource->fields as $field) {
            if (\in_array($field->type, [FieldType::Date, FieldType::DateTime], true)) {
                $fields[$field->name] ??= $this->labels->field($resource, $field);
            }
        }

        return $fields;
    }

    /** @return list<array{path: string, title: string}> the list's columns */
    public function defaultColumns(AdminResource $resource): array
    {
        return array_map(fn (Field $field): array => ['path' => $field->name, 'title' => $this->labels->field($resource, $field)], $resource->indexFields());
    }

    /** @return list<string> column titles (the label when a column has none) */
    public function titles(AdminResource $resource, ExportSettings $settings): array
    {
        $labels = $this->columns($resource);

        return array_map(static fn (array $column): string => $column['title'] !== '' ? $column['title'] : ($labels[$column['path']] ?? $column['path']), $settings->columns);
    }

    /**
     * The exported values, one list per record: numbers, booleans and null kept as such (JSON), dates as text in the
     * settings' format (or as dates with $nativeDates, for Excel), the rest as text.
     *
     * @param array<string, mixed> $query
     *
     * @return ($nativeDates is true ? list<list<scalar|\DateTimeInterface|null>> : list<list<scalar|null>>)
     */
    public function rows(AdminResource $resource, ExportSettings $settings, array $query = [], int $limit = CsvExporter::LIMIT, bool $nativeDates = false, ?\Closure $refine = null): array
    {
        $date = $settings->period['field'];
        [$from, $to] = Period::bounds($settings->period['range'], $settings->period['from'], $settings->period['to']);
        $period = $date !== null && isset($this->dateFields($resource)[$date]) && ($from !== null || $to !== null)
            ? static function (QueryBuilder $builder, string $alias) use ($date, $from, $to): void {
                if ($from !== null) {
                    $builder->andWhere(\sprintf('%s.%s >= :export_from', $alias, $date))->setParameter('export_from', $from);
                }
                if ($to !== null) {
                    $builder->andWhere(\sprintf('%s.%s < :export_to', $alias, $date))->setParameter('export_to', $to);
                }
            }
            : null;
        $records = $this->lists->all($resource, new Request($query), max(1, $limit), static function (QueryBuilder $builder, string $alias) use ($period, $refine): void {
            $period !== null && $period($builder, $alias);
            $refine !== null && $refine($builder, $alias);
        });
        $columns = array_column($settings->columns, 'path');
        $per = null; // the children field whose records give one row each
        foreach ($columns as $path) {
            $field = str_contains($path, '.') ? $resource->field(explode('.', $path)[0]) : null;
            if ($field !== null && $field->type === FieldType::Children) {
                $per = $field;
                break;
            }
        }
        $rows = [];
        foreach ($records as $record) {
            $children = [null];
            if ($per !== null) {
                $value = $this->properties->isReadable($record, $per->name) ? $this->properties->getValue($record, $per->name) : null;
                $children = is_iterable($value) ? array_values(array_filter([...$value], \is_object(...))) : [];
                $children = $children !== [] ? $children : [null];
            }
            foreach ($children as $child) {
                $rows[] = array_map(fn (string $path): mixed => $per !== null && str_starts_with($path, $per->name . '.')
                    ? $this->childValue($per, $child, substr($path, \strlen($per->name) + 1), $settings, $nativeDates)
                    : $this->value($resource, $record, $path, $settings, $nativeDates), $columns);
            }
        }

        return \array_slice($rows, 0, max(1, $limit));
    }

    /** @return scalar|\DateTimeInterface|null */
    private function childValue(Field $children, ?object $child, string $name, ExportSettings $settings, bool $nativeDates): mixed
    {
        $target = $this->target($children);
        $field = $target?->field($name);

        return $child !== null && $field !== null ? $this->scalar($child, $field, $settings, $nativeDates) : null;
    }

    /** @return scalar|\DateTimeInterface|null */
    private function value(AdminResource $resource, object $record, string $path, ExportSettings $settings, bool $nativeDates): mixed
    {
        $parts = explode('.', $path, 2);
        $name = $parts[0];
        $sub = $parts[1] ?? null;
        $field = $resource->field($name);
        if ($field === null) {
            return null;
        }
        if ($sub !== null) {
            $target = $this->target($field);
            $related = $this->properties->isReadable($record, $name) ? $this->properties->getValue($record, $name) : null;
            $subField = $target?->field($sub);

            return $target !== null && $subField !== null && \is_object($related) ? $this->scalar($related, $subField, $settings, $nativeDates) : null;
        }

        return $this->scalar($record, $field, $settings, $nativeDates);
    }

    /** @return scalar|\DateTimeInterface|null */
    private function scalar(object $record, Field $field, ExportSettings $settings, bool $nativeDates): mixed
    {
        $value = $this->properties->isReadable($record, $field->getPath()) ? $this->properties->getValue($record, $field->getPath()) : null;

        return match (true) {
            $value === null => null,
            $value instanceof \DateTimeInterface && $nativeDates => $field->type === FieldType::DateTime ? $value : \DateTimeImmutable::createFromInterface($value)->setTime(0, 0),
            $value instanceof \DateTimeInterface => $value->format($settings->dateFormat . ($field->type === FieldType::DateTime ? ' H:i' : '')),
            \is_bool($value) => $value,
            (\is_int($value) || \is_float($value)) && \in_array($field->type, self::NUMBERS, true) => $value,
            default => $this->text->text($record, $field),
        };
    }

    /** @param list<list<scalar|\DateTimeInterface|null>> $rows */
    private function csv(AdminResource $resource, ExportSettings $settings, array $rows): string
    {
        $out = fopen('php://temp', 'r+');
        if ($out === false) {
            throw new \RuntimeException('Cannot write the CSV.');
        }
        if ($settings->header) {
            fputcsv($out, $this->titles($resource, $settings), $settings->delimiter, escape: '');
        }
        foreach ($rows as $row) {
            fputcsv($out, array_map(static fn (mixed $value): string => match (true) {
                $value === null => '',
                \is_bool($value) => $value ? '1' : '0',
                \is_float($value) => str_replace('.', $settings->decimal, (string) $value),
                $value instanceof \DateTimeInterface => $value->format($settings->dateFormat),
                default => (string) $value,
            }, $row), $settings->delimiter, escape: '');
        }
        rewind($out);
        $csv = (string) stream_get_contents($out);
        fclose($out);

        return $settings->encoding === 'UTF-8' ? "\u{FEFF}" . $csv : mb_convert_encoding($csv, $settings->encoding, 'UTF-8');
    }

    private function target(Field $field): ?AdminResource
    {
        $entity = $field->getTargetEntity();
        $metadata = $entity !== null ? $this->registry->forEntity($entity) : null;
        // A relation to an abstract parent (a client or a prospect): the first admin of a subclass.
        $metadata ??= array_find($this->registry->all(), static fn ($m): bool => $entity !== null && is_a($m->entity, $entity, true));

        return $metadata !== null ? $this->registry->get($metadata->name) : null;
    }
}
