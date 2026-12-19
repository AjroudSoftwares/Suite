<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Import;

/**
 * Reads a CSV text: the delimiter (comma, semicolon or tab) is detected, a UTF-8 BOM dropped, Windows-1252 (old Excel)
 * converted, empty lines skipped, cells trimmed.
 *
 * @internal
 */
final class CsvReader
{
    /** @return array{0: list<string>, 1: list<list<string>>} the header and the rows */
    public static function parse(string $csv): array
    {
        $csv = str_starts_with($csv, "\u{FEFF}") ? substr($csv, 3) : $csv;
        if (!mb_check_encoding($csv, 'UTF-8')) {
            $csv = mb_convert_encoding($csv, 'UTF-8', 'Windows-1252');
        }
        $first = strtok($csv, "\n") ?: '';
        $counts = ['\t' => substr_count($first, "\t"), ';' => substr_count($first, ';'), ',' => substr_count($first, ',')];
        $delimiter = array_search(max($counts), $counts, true);
        $delimiter = $delimiter === '\t' ? "\t" : (string) $delimiter;

        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            return [[], []];
        }
        fwrite($stream, $csv);
        rewind($stream);
        $header = null;
        $rows = [];
        while (($row = fgetcsv($stream, null, $delimiter, '"', '')) !== false) {
            $row = array_map(static fn (?string $cell): string => trim((string) $cell), $row);
            if (array_filter($row, static fn (string $cell): bool => $cell !== '') === []) {
                continue;
            }
            if ($header === null) {
                $header = $row;
                continue;
            }
            $rows[] = $row;
        }
        fclose($stream);

        return [$header ?? [], $rows];
    }
}
