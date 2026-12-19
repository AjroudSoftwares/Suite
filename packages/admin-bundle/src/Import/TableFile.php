<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Import;

use AjroudSoftwares\AdminBundle\Export\XlsxWriter;
use Symfony\Component\HttpFoundation\Response;

/**
 * The import's spreadsheet files: reads an upload, CSV or Excel (by its content, whatever its name), and answers the
 * template or the rejected lines in the format the user works with. The table travels between steps as JSON.
 *
 * @internal
 */
final class TableFile
{
    /** @return array{0: list<string>, 1: list<list<string>>} the header and the rows */
    public static function read(string $path): array
    {
        $bytes = (string) file_get_contents($path, length: 4);

        return XlsxReader::sniff($bytes) ? XlsxReader::read($path) : CsvReader::parse((string) file_get_contents($path));
    }

    /** @param list<list<string>> $rows */
    public static function download(array $rows, string $basename, bool $xlsx): Response
    {
        return $xlsx
            ? CsvWriter::download(XlsxWriter::write($rows, header: true), $basename . '.xlsx', XlsxWriter::MIME_TYPE)
            : CsvWriter::download(CsvWriter::write($rows, ';'), $basename . '.csv');
    }

    /** @param list<mixed> $table */
    public static function encode(array $table): string
    {
        return json_encode($table, \JSON_THROW_ON_ERROR | \JSON_INVALID_UTF8_SUBSTITUTE);
    }

    /** @return list<list<string>> rows stored with encode() (empty when missing) */
    public static function rows(mixed $json): array
    {
        return self::cells(\is_string($json) ? json_decode($json, true) : null);
    }

    /** @return array{0: list<string>, 1: list<list<string>>} a table stored with encode([$header, $rows]) */
    public static function table(mixed $json): array
    {
        $decoded = \is_string($json) ? json_decode($json, true) : null;

        return \is_array($decoded) ? [self::cells([$decoded[0] ?? null])[0] ?? [], self::cells($decoded[1] ?? null)] : [[], []];
    }

    /** @return list<list<string>> */
    private static function cells(mixed $rows): array
    {
        $cells = [];
        foreach (\is_array($rows) ? $rows : [] as $row) {
            if (\is_array($row)) {
                $cells[] = array_values(array_map(static fn (mixed $cell): string => \is_scalar($cell) ? (string) $cell : '', $row));
            }
        }

        return $cells;
    }
}
