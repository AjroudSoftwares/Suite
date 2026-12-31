<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Import;

/**
 * How a file is imported into an admin: per field, the column it comes from (by title) or a fixed value, and its
 * transformation rules (ValueTransformer); the mode (create, update, create or update, skip existing) and the key
 * fields that find an existing record; whether missing related records are created; whether an empty cell leaves an
 * existing record's value as it is (keepFilled) or empties it. With `lines`, rows are grouped
 * into documents (an invoice and its lines): the first row of a group fills the document, each row adds a record of
 * a children field (`field`) from the sources `fields`; `group` is the column whose value groups rows. Plain arrays
 * in and out (toArray()/fromArray()), so settings can be saved as profiles.
 */
final readonly class ImportSettings
{
    public const string CREATE = 'create';
    public const string UPDATE = 'update';
    public const string UPSERT = 'upsert';
    public const string SKIP = 'skip';
    public const array MODES = [self::CREATE, self::UPSERT, self::UPDATE, self::SKIP];

    /**
     * @param array<string, array{column: ?string, value: ?string, rules: string}> $fields field name => source
     * @param list<string>                                                         $keys   fields matching an existing record
     * @param array{field: string, group: ?string, fields: array<string, array{column: ?string, value: ?string, rules: string}>}|null $lines
     */
    public function __construct(
        public array $fields = [],
        public string $mode = self::CREATE,
        public array $keys = [],
        public bool $createMissing = false,
        public ?array $lines = null,
        public bool $keepFilled = false,
    ) {
    }

    /**
     * @param array<mixed>      $data   as from toArray(), a profile or the import form; a column may be a list of
     *                                  alternatives (a preset), the first one in the file is used
     * @param list<string>|null $header the file's column titles: columns are matched ignoring case and accents
     */
    public static function fromArray(array $data, ?array $header = null): self
    {
        $fields = self::sources($data['fields'] ?? null, $header);
        $lines = \is_array($data['lines'] ?? null) ? $data['lines'] : [];
        $lines = \is_string($lines['field'] ?? null) && $lines['field'] !== '' ? [
            'field' => $lines['field'],
            'group' => self::column($lines['group'] ?? null, $header),
            'fields' => self::sources($lines['fields'] ?? null, $header),
        ] : null;
        $mode = \is_string($data['mode'] ?? null) && \in_array($data['mode'], self::MODES, true) ? $data['mode'] : self::CREATE;
        $keys = array_values(array_filter(\is_array($data['keys'] ?? null) ? $data['keys'] : [], static fn (mixed $key): bool => \is_string($key) && $key !== ''));

        return new self($fields, $mode, $mode === self::CREATE ? [] : $keys, (bool) ($data['createMissing'] ?? false), $lines, (bool) ($data['keepFilled'] ?? false));
    }

    /**
     * @param list<string>|null $header
     *
     * @return array<string, array{column: ?string, value: ?string, rules: string}>
     */
    private static function sources(mixed $data, ?array $header): array
    {
        $fields = [];
        foreach (\is_array($data) ? $data : [] as $name => $source) {
            if (!\is_string($name) || !\is_array($source)) {
                continue;
            }
            $column = self::column($source['column'] ?? null, $header);
            $value = \is_string($source['value'] ?? null) && $source['value'] !== '' ? $source['value'] : null;
            if ($column === null && $value === null) {
                continue;
            }
            $fields[$name] = ['column' => $column, 'value' => $column === null ? $value : null, 'rules' => \is_string($source['rules'] ?? null) ? trim($source['rules']) : ''];
        }

        return $fields;
    }

    /**
     * The column to use: the first alternative in the header, as the header spells it (case and accents aside), or
     * the first alternative when the header has none of them (shown as missing).
     *
     * @param list<string>|null $header
     */
    private static function column(mixed $column, ?array $header): ?string
    {
        $candidates = array_values(array_filter(\is_array($column) ? $column : [$column], static fn (mixed $name): bool => \is_string($name) && $name !== ''));
        if ($candidates === []) {
            return null;
        }
        $keys = array_map(ValueReader::key(...), $header ?? []);
        foreach ($candidates as $candidate) {
            if (\in_array($candidate, $header ?? [], true)) {
                return $candidate;
            }
            $index = array_search(ValueReader::key($candidate), $keys, true);
            if ($index !== false && isset($header[$index])) {
                return $header[$index];
            }
        }

        return $candidates[0];
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return ['fields' => $this->fields, 'mode' => $this->mode, 'keys' => $this->keys, 'createMissing' => $this->createMissing, 'keepFilled' => $this->keepFilled, 'lines' => $this->lines];
    }

    /** @return list<string> the transformation errors, by field (empty when every rule is valid) */
    public function ruleErrors(): array
    {
        $errors = [];
        $sources = $this->fields;
        foreach ($this->lines['fields'] ?? [] as $name => $source) {
            $sources[($this->lines['field'] ?? '') . '.' . $name] = $source;
        }
        foreach ($sources as $name => $source) {
            try {
                ValueTransformer::parse($source['rules']);
            } catch (\InvalidArgumentException $exception) {
                $errors[] = $name . ': ' . $exception->getMessage();
            }
        }

        return $errors;
    }

    /**
     * Settings as the import page posts them: per field a column title, or "__fixed" and the value, and its rules.
     *
     * @param array<mixed> $form
     */
    public static function fromForm(array $form): self
    {
        $sources = static function (mixed $rows): array {
            $fields = [];
            foreach (\is_array($rows) ? $rows : [] as $name => $source) {
                if (\is_array($source)) {
                    $text = \is_string($source['rules'] ?? null) ? $source['rules'] : '';
                    $fixed = ($source['column'] ?? null) === '__fixed';
                    $fields[$name] = ['column' => $fixed ? null : ($source['column'] ?? null), 'value' => $fixed ? $text : null, 'rules' => $fixed ? '' : $text];
                }
            }

            return $fields;
        };
        $lines = \is_array($form['lines'] ?? null) ? $form['lines'] : [];
        $field = \is_string($lines['field'] ?? null) ? $lines['field'] : '';
        $map = \is_array($lines['map'] ?? null) ? $lines['map'] : [];

        return self::fromArray(['fields' => $sources($form['fields'] ?? null), 'lines' => ['field' => $field, 'group' => $lines['group'] ?? null, 'fields' => $sources($map[$field] ?? null)]] + $form);
    }
}
