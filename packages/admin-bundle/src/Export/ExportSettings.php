<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Export;

/**
 * How records are exported: the columns (a field, or "relation.field" for a field of a related record) with their
 * titles, in order; the file format and its options; the period on a date field. Plain arrays in and out
 * (toArray()/fromArray()), so settings can be saved as profiles.
 *
 * @internal
 */
final readonly class ExportSettings
{
    public const array FORMATS = ['csv', 'xlsx', 'json'];
    public const array DELIMITERS = [';' => 'semicolon', ',' => 'comma', "\t" => 'tab'];
    public const array ENCODINGS = ['UTF-8', 'Windows-1252'];
    public const array DATE_FORMATS = ['Y-m-d', 'd/m/Y', 'm/d/Y', 'd.m.Y'];

    /**
     * @param list<array{path: string, title: string}>                   $columns
     * @param array{field: ?string, range: string, from: ?string, to: ?string} $period
     */
    public function __construct(
        public array $columns = [],
        public string $format = 'csv',
        public string $delimiter = ';',
        public string $encoding = 'UTF-8',
        public string $decimal = ',',
        public string $dateFormat = 'Y-m-d',
        public bool $header = true,
        public array $period = ['field' => null, 'range' => 'all', 'from' => null, 'to' => null],
    ) {
    }

    /** @param array<mixed> $data as from toArray(), a profile or the export form */
    public static function fromArray(array $data): self
    {
        $columns = [];
        foreach (\is_array($data['columns'] ?? null) ? $data['columns'] : [] as $column) {
            $path = \is_array($column) && \is_string($column['path'] ?? null) ? trim($column['path']) : '';
            if ($path !== '') {
                $columns[] = ['path' => $path, 'title' => \is_string($column['title'] ?? null) ? trim($column['title']) : ''];
            }
        }
        $period = \is_array($data['period'] ?? null) ? $data['period'] : [];
        $text = static fn (mixed $value): ?string => \is_string($value) && trim($value) !== '' ? trim($value) : null;
        $pick = static fn (mixed $value, array $allowed, string $default): string => \is_string($value) && \in_array($value, $allowed, true) ? $value : $default;

        return new self(
            $columns,
            $pick($data['format'] ?? null, self::FORMATS, 'csv'),
            $pick($data['delimiter'] ?? null, array_keys(self::DELIMITERS), ';'),
            $pick($data['encoding'] ?? null, self::ENCODINGS, 'UTF-8'),
            $pick($data['decimal'] ?? null, ['.', ','], ','),
            $pick($data['dateFormat'] ?? null, self::DATE_FORMATS, 'Y-m-d'),
            !\array_key_exists('header', $data) || (bool) $data['header'],
            [
                'field' => $text($period['field'] ?? null),
                'range' => $pick($period['range'] ?? null, Period::RANGES, 'all'),
                'from' => $text($period['from'] ?? null),
                'to' => $text($period['to'] ?? null),
            ],
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'columns' => $this->columns, 'format' => $this->format, 'delimiter' => $this->delimiter, 'encoding' => $this->encoding,
            'decimal' => $this->decimal, 'dateFormat' => $this->dateFormat, 'header' => $this->header, 'period' => $this->period,
        ];
    }
}
