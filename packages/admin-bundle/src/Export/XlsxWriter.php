<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Export;

/**
 * Writes rows to an Excel workbook (.xlsx) with one sheet: numbers stay numbers, booleans booleans, dates real dates
 * (in the given Excel format), text is never read as a formula. The first row can be a header: bold, frozen, with
 * filter buttons. Column widths follow the content. No dependency: the zip extension (ext-zip).
 *
 *     $bytes = XlsxWriter::write([['Name', 'Total'], ['Acme', 1746.5]], header: true);
 */
final class XlsxWriter
{
    /** The media type of an .xlsx file. */
    public const string MIME_TYPE = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    /** Excel number formats for the date formats of ExportSettings. */
    public const array DATE_FORMATS = ['Y-m-d' => 'yyyy-mm-dd', 'd/m/Y' => 'dd/mm/yyyy', 'm/d/Y' => 'mm/dd/yyyy', 'd.m.Y' => 'dd.mm.yyyy'];

    private const int MAX_TEXT = 32767;

    /**
     * @param iterable<iterable<mixed>> $rows       cells: string, int, float, bool, null or \DateTimeInterface (anything else as text)
     * @param bool                      $header     the first row is a header
     * @param string                    $dateFormat an Excel number format for dates; times add " hh:mm"
     */
    public static function write(iterable $rows, bool $header = false, string $dateFormat = 'yyyy-mm-dd', string $sheet = 'Sheet1'): string
    {
        $xml = '';
        $widths = [];
        $count = 0;
        foreach ($rows as $row) {
            ++$count;
            $cells = '';
            $column = 0;
            foreach ($row as $value) {
                $reference = self::column($column) . $count;
                [$cell, $length] = self::cell($reference, $value, $header && $count === 1);
                $cells .= $cell;
                $widths[$column] = max($widths[$column] ?? 0, $length);
                ++$column;
            }
            $xml .= \sprintf('<row r="%d">%s</row>', $count, $cells);
        }

        $columns = '';
        foreach ($widths as $index => $length) {
            $columns .= \sprintf('<col min="%1$d" max="%1$d" width="%2$d" customWidth="1"/>', $index + 1, min(60, max(8, $length + 2)));
        }
        $last = self::column(max(0, \count($widths) - 1)) . max(1, $count);
        $frozen = $header && $count > 0 ? '<pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/>' : '';
        $worksheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<sheetViews><sheetView workbookViewId="0">' . $frozen . '</sheetView></sheetViews>'
            . ($columns !== '' ? '<cols>' . $columns . '</cols>' : '')
            . '<sheetData>' . $xml . '</sheetData>'
            . ($header && $count > 0 && $widths !== [] ? '<autoFilter ref="A1:' . $last . '"/>' : '')
            . '</worksheet>';

        return self::package($worksheet, self::styles($dateFormat), self::escape(mb_substr(self::sheetName($sheet), 0, 31)));
    }

    /** @return array{0: string, 1: int} the cell's XML and its width in characters */
    private static function cell(string $reference, mixed $value, bool $header): array
    {
        $style = $header ? ' s="1"' : '';

        return match (true) {
            $value === null || $value === '' => ['', 0],
            \is_bool($value) => [\sprintf('<c r="%s" t="b"%s><v>%d</v></c>', $reference, $style, $value ? 1 : 0), 5],
            \is_int($value) => [\sprintf('<c r="%s"%s><v>%d</v></c>', $reference, $style, $value), \strlen((string) $value)],
            \is_float($value) && is_finite($value) => [\sprintf('<c r="%s"%s><v>%s</v></c>', $reference, $style, self::number($value)), min(15, \strlen(self::number($value)))],
            $value instanceof \DateTimeInterface => self::date($reference, $value),
            default => self::text($reference, self::string($value), $style),
        };
    }

    /** @return array{0: string, 1: int} */
    private static function date(string $reference, \DateTimeInterface $value): array
    {
        $days = ($value->getTimestamp() + $value->getOffset()) / 86400 + 25569; // 1970-01-01 is day 25569
        $time = $value->format('H:i:s') !== '00:00:00';

        return [\sprintf('<c r="%s" s="%d"><v>%s</v></c>', $reference, $time ? 3 : 2, self::number($time ? $days : floor($days))), $time ? 16 : 10];
    }

    /** @return array{0: string, 1: int} */
    private static function text(string $reference, string $text, string $style): array
    {
        $text = (string) preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', mb_substr($text, 0, self::MAX_TEXT));
        $lines = explode("\n", $text);

        return [
            \sprintf('<c r="%s" t="inlineStr"%s><is><t xml:space="preserve">%s</t></is></c>', $reference, $style, self::escape($text)),
            max(array_map(mb_strlen(...), $lines)),
        ];
    }

    private static function string(mixed $value): string
    {
        return match (true) {
            \is_string($value) => mb_check_encoding($value, 'UTF-8') ? $value : mb_convert_encoding($value, 'UTF-8', 'Windows-1252'),
            \is_scalar($value), $value instanceof \Stringable => (string) $value,
            $value instanceof \BackedEnum => (string) $value->value,
            $value instanceof \UnitEnum => $value->name,
            default => '',
        };
    }

    private static function number(float $value): string
    {
        $text = rtrim(rtrim(\sprintf('%.10F', $value), '0'), '.');

        return $text === '-0' || $text === '' ? '0' : $text;
    }

    /** 0 => "A", 27 => "AB" */
    private static function column(int $index): string
    {
        $name = '';
        for (++$index; $index > 0; $index = intdiv($index - 1, 26)) {
            $name = \chr(65 + ($index - 1) % 26) . $name;
        }

        return $name;
    }

    private static function sheetName(string $name): string
    {
        $name = trim(str_replace(['\\', '/', '?', '*', '[', ']', ':'], ' ', $name));

        return $name !== '' ? $name : 'Sheet1';
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, \ENT_XML1 | \ENT_QUOTES, 'UTF-8');
    }

    /** Styles: 0 default, 1 bold header, 2 date, 3 date and time. */
    private static function styles(string $dateFormat): string
    {
        $format = self::escape($dateFormat);

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<numFmts count="2"><numFmt numFmtId="164" formatCode="' . $format . '"/><numFmt numFmtId="165" formatCode="' . $format . ' hh:mm"/></numFmts>'
            . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
            . '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
            . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="4"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            . '<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '<xf numFmtId="165" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/></cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>';
    }

    private static function package(string $worksheet, string $styles, string $sheet): string
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new \ZipArchive();
        if ($path === false || $zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Cannot write the Excel file.');
        }
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="' . $sheet . '" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>');
        $zip->addFromString('xl/styles.xml', $styles);
        $zip->addFromString('xl/worksheets/sheet1.xml', $worksheet);
        $zip->close();
        $content = (string) file_get_contents($path);
        unlink($path);

        return $content;
    }
}
