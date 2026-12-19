<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Import;

/**
 * Reads the first visible sheet of an Excel workbook (.xlsx) as text, like CsvReader reads a CSV: the first non-empty
 * row is the header, empty rows are skipped, cells trimmed. Dates (cells with a date format) become 2026-12-31 or
 * 2026-12-31 14:30, numbers plain text with a dot (1746.5), booleans 1 or 0, formulas their last computed value.
 * No dependency: ZipArchive and DOM.
 */
final class XlsxReader
{
    /** Largest uncompressed part accepted (a guard against zip bombs). */
    public const int MAX_PART_BYTES = 64 * 1024 * 1024;

    private const string RELATIONSHIPS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    private const string STRICT_RELATIONSHIPS = 'http://purl.oclc.org/ooxml/officeDocument/relationships';
    private const string PACKAGE = 'http://schemas.openxmlformats.org/package/2006/relationships';

    /** True when the bytes start like a zip archive (an .xlsx). */
    public static function sniff(string $bytes): bool
    {
        return str_starts_with($bytes, "PK\x03\x04");
    }

    /**
     * @param string $path the .xlsx file
     *
     * @return array{0: list<string>, 1: list<list<string>>} the header and the rows; both empty when unreadable
     */
    public static function read(string $path): array
    {
        if (!class_exists(\ZipArchive::class)) {
            return [[], []];
        }
        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::RDONLY) !== true) {
            return [[], []];
        }
        try {
            $sheet = self::sheetPath($zip);
            $document = $sheet !== null ? self::xml($zip, $sheet) : null;
            if ($document === null) {
                return [[], []];
            }
            $strings = self::sharedStrings($zip);
            [$dates, $date1904] = [self::dateStyles($zip), self::date1904($zip)];

            return self::table($document, $strings, $dates, $date1904);
        } finally {
            $zip->close();
        }
    }

    /**
     * @param list<string>     $strings
     * @param array<int, bool> $dates   style index => has a date format
     *
     * @return array{0: list<string>, 1: list<list<string>>}
     */
    private static function table(\DOMDocument $document, array $strings, array $dates, bool $date1904): array
    {
        $ns = (string) $document->documentElement?->namespaceURI;
        $header = null;
        $rows = [];
        foreach ($document->getElementsByTagNameNS($ns, 'row') as $row) {
            $cells = [];
            $next = 0;
            foreach ($row->childNodes as $cell) {
                if (!$cell instanceof \DOMElement || $cell->localName !== 'c') {
                    continue;
                }
                $index = $cell->hasAttribute('r') ? self::column($cell->getAttribute('r')) : $next;
                $next = $index + 1;
                $cells[$index] = trim(self::value($cell, $ns, $strings, $dates, $date1904));
            }
            if (array_filter($cells, static fn (string $cell): bool => $cell !== '') === []) {
                continue;
            }
            $line = [];
            for ($i = 0, $last = max([0, ...array_keys($cells)]); $i <= $last; ++$i) {
                $line[] = $cells[$i] ?? '';
            }
            if ($header === null) {
                $header = $line;
                continue;
            }
            $rows[] = $line;
        }

        return [$header ?? [], $rows];
    }

    /**
     * @param list<string>     $strings
     * @param array<int, bool> $dates
     */
    private static function value(\DOMElement $cell, string $ns, array $strings, array $dates, bool $date1904): string
    {
        $type = $cell->getAttribute('t');
        if ($type === 'inlineStr') {
            $inline = $cell->getElementsByTagNameNS($ns, 'is')->item(0);

            return $inline instanceof \DOMElement ? self::text($inline, $ns) : '';
        }
        $v = $cell->getElementsByTagNameNS($ns, 'v')->item(0)->textContent ?? '';

        return match ($type) {
            's' => $strings[(int) $v] ?? '',
            'b' => $v === '1' ? '1' : '0',
            'e' => '',
            'str' => $v,
            'd' => ($date = date_create_immutable($v)) !== false ? self::formatDate($date) : $v,
            default => !is_numeric($v) ? $v : (($dates[(int) $cell->getAttribute('s')] ?? false) ? self::serial((float) $v, $date1904) : self::number((float) $v)),
        };
    }

    /** "1746", "0.1", "-3.25": never an exponent, never float noise. */
    private static function number(float $value): string
    {
        if (!is_finite($value)) {
            return '';
        }
        if (floor($value) === $value && abs($value) < 1e15) {
            return \sprintf('%.0f', $value);
        }
        $text = rtrim(rtrim(\sprintf('%.10F', $value), '0'), '.');

        return $text === '-0' ? '0' : $text;
    }

    /** An Excel date number (days since 1899-12-30, or 1904-01-01) as 2026-12-31, 2026-12-31 14:30 or 14:30. */
    private static function serial(float $days, bool $date1904): string
    {
        $date = new \DateTimeImmutable($date1904 ? '1904-01-01' : '1899-12-30', new \DateTimeZone('UTC'));
        $date = $date->modify(\sprintf('%+d seconds', (int) round($days * 86400)));

        return $days < 1 && $days >= 0 ? $date->format($date->format('s') === '00' ? 'H:i' : 'H:i:s') : self::formatDate($date);
    }

    private static function formatDate(\DateTimeImmutable $date): string
    {
        return match (true) {
            $date->format('H:i:s') === '00:00:00' => $date->format('Y-m-d'),
            $date->format('s') === '00' => $date->format('Y-m-d H:i'),
            default => $date->format('Y-m-d H:i:s'),
        };
    }

    /** "C7" => 2 */
    private static function column(string $reference): int
    {
        $index = 0;
        foreach (str_split(strtoupper((string) preg_replace('/\d+$/', '', $reference))) as $letter) {
            $index = $index * 26 + (\ord($letter) - 64);
        }

        return max(0, $index - 1);
    }

    /** The text of a string item, rich-text runs joined, phonetic hints left out. */
    private static function text(\DOMElement $item, string $ns): string
    {
        $text = '';
        foreach ($item->getElementsByTagNameNS($ns, 't') as $t) {
            if ($t->parentNode?->localName !== 'rPh') {
                $text .= $t->textContent;
            }
        }

        return $text;
    }

    /** The path of the first visible sheet, from the workbook and its relationships. */
    private static function sheetPath(\ZipArchive $zip): ?string
    {
        $workbook = self::xml($zip, 'xl/workbook.xml');
        $relations = self::xml($zip, 'xl/_rels/workbook.xml.rels');
        if ($workbook === null || $relations === null) {
            return $zip->locateName('xl/worksheets/sheet1.xml') !== false ? 'xl/worksheets/sheet1.xml' : null;
        }
        $targets = [];
        foreach ($relations->getElementsByTagNameNS(self::PACKAGE, 'Relationship') as $relation) {
            $targets[$relation->getAttribute('Id')] = $relation->getAttribute('Target');
        }
        foreach ($workbook->getElementsByTagNameNS((string) $workbook->documentElement?->namespaceURI, 'sheet') as $sheet) {
            $id = $sheet->getAttributeNS(self::RELATIONSHIPS, 'id') ?: $sheet->getAttributeNS(self::STRICT_RELATIONSHIPS, 'id');
            if (\in_array($sheet->getAttribute('state'), ['hidden', 'veryHidden'], true) || !isset($targets[$id])) {
                continue;
            }

            return str_starts_with($targets[$id], '/') ? ltrim($targets[$id], '/') : 'xl/' . $targets[$id];
        }

        return null;
    }

    /** @return list<string> */
    private static function sharedStrings(\ZipArchive $zip): array
    {
        $document = self::xml($zip, 'xl/sharedStrings.xml');
        if ($document === null) {
            return [];
        }
        $ns = (string) $document->documentElement?->namespaceURI;
        $strings = [];
        foreach ($document->getElementsByTagNameNS($ns, 'si') as $item) {
            $strings[] = self::text($item, $ns);
        }

        return $strings;
    }

    /** @return array<int, bool> cell style index => its number format shows a date */
    private static function dateStyles(\ZipArchive $zip): array
    {
        $document = self::xml($zip, 'xl/styles.xml');
        if ($document === null) {
            return [];
        }
        $ns = (string) $document->documentElement?->namespaceURI;
        $custom = [];
        foreach ($document->getElementsByTagNameNS($ns, 'numFmt') as $format) {
            $code = (string) preg_replace(['/"[^"]*"/', '/\\\\./', '/\[[^\]]*\]/'], '', $format->getAttribute('formatCode'));
            $custom[(int) $format->getAttribute('numFmtId')] = preg_match('/[dmyhs]/i', $code) === 1;
        }
        $dates = [];
        $styles = $document->getElementsByTagNameNS($ns, 'cellXfs')->item(0);
        if ($styles instanceof \DOMElement) {
            $index = 0;
            foreach ($styles->childNodes as $style) {
                if ($style instanceof \DOMElement && $style->localName === 'xf') {
                    $id = (int) $style->getAttribute('numFmtId');
                    $dates[$index++] = $custom[$id] ?? (($id >= 14 && $id <= 22) || ($id >= 45 && $id <= 47) || ($id >= 27 && $id <= 36) || ($id >= 50 && $id <= 58));
                }
            }
        }

        return $dates;
    }

    private static function date1904(\ZipArchive $zip): bool
    {
        $workbook = self::xml($zip, 'xl/workbook.xml');
        $properties = $workbook?->getElementsByTagNameNS((string) $workbook->documentElement?->namespaceURI, 'workbookPr')->item(0);

        return $properties instanceof \DOMElement && \in_array($properties->getAttribute('date1904'), ['1', 'true'], true);
    }

    private static function xml(\ZipArchive $zip, string $name): ?\DOMDocument
    {
        $stat = $zip->statName($name);
        if ($stat === false || $stat['size'] > self::MAX_PART_BYTES) {
            return null;
        }
        $content = $zip->getFromName($name);
        if (!\is_string($content) || $content === '') {
            return null;
        }
        $document = new \DOMDocument();
        $errors = libxml_use_internal_errors(true);
        $loaded = $document->loadXML($content, \LIBXML_NONET | \LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($errors);

        return $loaded ? $document : null;
    }
}
