<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Import;

use AjroudSoftwares\AdminBundle\Field\Field;
use AjroudSoftwares\AdminBundle\Resource\AdminResource;
use AjroudSoftwares\AdminBundle\Twig\LabelTranslator;

/**
 * Runs import settings on rows: flat records, or documents with lines when the settings name a children field. The
 * import page uses it, and so can your jobs and APIs: describe() tells what an import can fill, guess() maps a header,
 * chunks() cuts a large table into parts that keep each document whole, and run() on a part numbers lines as in the
 * whole file (rows keep their position as key).
 */
final readonly class ImportRunner
{
    public function __construct(
        private CsvImporter $importer,
        private LineImporter $lines,
        private LabelTranslator $labels,
    ) {
    }

    /**
     * What an import into an admin can fill, as plain data (for an API or an AI agent): the fields a column can fill
     * (name, label, type, whether it can find an existing record), the children fields importable as lines with
     * theirs, the modes and the transformation rules with an example each.
     *
     * @return array{fields: list<array{name: string, label: string, type: string, key: bool}>, lines: list<array{field: string, label: string, fields: list<array{name: string, label: string, type: string, key: bool}>}>, modes: list<string>, rules: array<string, string>}
     */
    public function describe(AdminResource $resource): array
    {
        $lines = [];
        foreach ($this->lines->lineFields($resource) as $name => $line) {
            $lines[] = ['field' => $name, 'label' => $this->labels->field($resource, $line['field']), 'fields' => $this->fieldList($line['resource'], $line['fields'], [])];
        }

        return ['fields' => $this->fieldList($resource, $this->importer->fields($resource), $this->importer->keyFields($resource)), 'lines' => $lines, 'modes' => ImportSettings::MODES, 'rules' => ValueTransformer::RULES];
    }

    /**
     * Settings guessed from a header, as the import page proposes them: each field from the column titled like its
     * name or label, and lines when the header names fields of a children admin.
     *
     * @param list<string> $header
     */
    public function guess(AdminResource $resource, array $header): ImportSettings
    {
        return $this->lines->guess($resource, $header, $this->importer->guess($resource, $header));
    }

    /**
     * Checks (dry run, nothing saved) or imports rows; the header is line 1, row key 0 is line 2. At most 2,000 rows
     * at a time. `records` gives the id of the record each row created, updated or matched, by row key (flat rows).
     * A `$match` finds the existing record of a flat row by its key, for a caller that knows more than the key fields
     * (an id in another system); the key fields are tried when it returns null, and an empty key is then a new record.
     *
     * @param list<string>              $header
     * @param array<int, list<string>> $rows
     * @param ?\Closure(int): ?object  $match
     *
     * @return array{valid: int, created: int, updated: int, skipped: int, lines: int, errors: array<int, list<string>>, records: array<int, string>, changes: list<array{admin: string, id: string, before: array<string, mixed>|null, after: array<string, mixed>}>}
     */
    public function run(AdminResource $resource, array $header, array $rows, ImportSettings $settings, bool $save, ?\Closure $match = null): array
    {
        return $this->hasLines($resource, $settings)
            ? $this->lines->run($resource, $header, $rows, $settings, $save) + ['records' => []]
            : $this->importer->run($resource, $header, $rows, $settings, $save, $match) + ['lines' => 0];
    }

    /**
     * The rows in parts of about $size, keyed by their position in the file; the rows of one document stay together.
     *
     * @param list<string>             $header
     * @param array<int, list<string>> $rows
     *
     * @return list<array<int, list<string>>>
     */
    public function chunks(AdminResource $resource, array $header, array $rows, ImportSettings $settings, int $size = 100): array
    {
        if (!$this->hasLines($resource, $settings)) {
            return array_chunk($rows, max(1, $size), true);
        }
        $chunks = [];
        $chunk = [];
        foreach (LineImporter::groups($header, $rows, $settings->lines['group'] ?? null) as $group) {
            foreach (array_keys($group) as $line) {
                $chunk[$line - 2] = $rows[$line - 2];
            }
            if (\count($chunk) >= $size) {
                [$chunks[], $chunk] = [$chunk, []];
            }
        }

        return $chunk !== [] ? [...$chunks, $chunk] : $chunks;
    }

    /**
     * @param array<string, Field> $fields
     * @param array<string, Field> $keys
     *
     * @return list<array{name: string, label: string, type: string, key: bool}>
     */
    private function fieldList(AdminResource $resource, array $fields, array $keys): array
    {
        $list = [];
        foreach ($fields as $field) {
            $list[] = ['name' => $field->name, 'label' => $this->labels->field($resource, $field), 'type' => $field->type->value, 'key' => isset($keys[$field->name])];
        }

        return $list;
    }

    private function hasLines(AdminResource $resource, ImportSettings $settings): bool
    {
        return $settings->lines !== null && isset($this->lines->lineFields($resource)[$settings->lines['field']]);
    }
}
