<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Tests\Unit;

use AjroudSoftwares\AdminBundle\Export\XlsxWriter;
use AjroudSoftwares\AdminBundle\Import\XlsxReader;
use PHPUnit\Framework\TestCase;

/** The Excel writer and reader: a round trip, and a workbook shaped like Excel's own (shared strings, styles). */
final class XlsxTest extends TestCase
{
    private string $file = '';

    protected function setUp(): void
    {
        $this->file = (string) tempnam(sys_get_temp_dir(), 'xlsx');
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
    }

    public function testRoundTrip(): void
    {
        file_put_contents($this->file, XlsxWriter::write([
            ['Name', 'Total', 'Paid', 'Date', 'At', 'Note'],
            ['Acme & Co <tn>', 1746.5, true, new \DateTimeImmutable('2026-12-31'), new \DateTimeImmutable('2026-12-31 14:30'), '=1+1'],
            [],
            ['Café', 3, false, null, null, "two\nlines"],
            ['', 0.1 + 0.2, null, null, null, null, 'beyond the header'],
        ], header: true, dateFormat: 'dd/mm/yyyy', sheet: 'Factures / 2026'));

        [$header, $rows] = XlsxReader::read($this->file);
        $this->assertSame(['Name', 'Total', 'Paid', 'Date', 'At', 'Note'], $header);
        $this->assertSame([
            ['Acme & Co <tn>', '1746.5', '1', '2026-12-31', '2026-12-31 14:30', '=1+1'],
            ['Café', '3', '0', '', '', "two\nlines"],
            ['', '0.3', '', '', '', '', 'beyond the header'],
        ], $rows, 'empty rows skipped, dates read back as dates, a formula-looking text stays text');

        $zip = new \ZipArchive();
        $zip->open($this->file);
        $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $this->assertStringContainsString('state="frozen"', $sheet, 'the header stays visible');
        $this->assertStringContainsString('<autoFilter ref="A1:G5"/>', $sheet);
        $this->assertStringContainsString('formatCode="dd/mm/yyyy"', (string) $zip->getFromName('xl/styles.xml'));
        $this->assertStringContainsString('name="Factures   2026"', (string) $zip->getFromName('xl/workbook.xml'));
        $zip->close();
    }

    public function testExcelShapedWorkbook(): void
    {
        $ns = 'xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"';
        $zip = new \ZipArchive();
        $zip->open($this->file, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $zip->addFromString('xl/workbook.xml', "<workbook $ns><workbookPr/><sheets><sheet name=\"Hidden\" sheetId=\"1\" state=\"hidden\" r:id=\"rId1\"/><sheet name=\"Data\" sheetId=\"2\" r:id=\"rId2\"/></sheets></workbook>");
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Target="worksheets/sheet1.xml" Type="x"/><Relationship Id="rId2" Target="/xl/worksheets/sheet2.xml" Type="x"/></Relationships>');
        $zip->addFromString('xl/sharedStrings.xml', "<sst $ns><si><t>Client</t></si><si><r><t>Due </t></r><r><rPr><b/></rPr><t>date</t></r><rPh><t>x</t></rPh></si><si><t xml:space=\"preserve\"> Amount </t></si><si><t>Ben Ali</t></si></sst>");
        $zip->addFromString('xl/styles.xml', "<styleSheet $ns><numFmts><numFmt numFmtId=\"164\" formatCode=\"&quot;TND&quot; #,##0.000\"/><numFmt numFmtId=\"165\" formatCode=\"[\$-40C]d mmmm yyyy\"/></numFmts><cellXfs><xf numFmtId=\"0\"/><xf numFmtId=\"14\"/><xf numFmtId=\"164\"/><xf numFmtId=\"165\"/></cellXfs></styleSheet>");
        $zip->addFromString('xl/worksheets/sheet1.xml', "<worksheet $ns><sheetData><row r=\"1\"><c r=\"A1\" t=\"inlineStr\"><is><t>hidden</t></is></c></row></sheetData></worksheet>");
        $zip->addFromString('xl/worksheets/sheet2.xml', "<worksheet $ns><sheetData>"
            . '<row r="1"><c r="A1" t="s"><v>0</v></c><c r="B1" t="s"><v>1</v></c><c r="D1" t="s"><v>2</v></c></row>'
            . '<row r="3"><c r="A3" t="s"><v>3</v></c><c r="B3" s="1"><v>46387</v></c><c r="C3" t="e"><v>#N/A</v></c><c r="D3" s="2"><f>SUM(1,2)</f><v>1234.5</v></c><c r="E3" s="3"><v>46022.5</v></c></row>'
            . '</sheetData></worksheet>');
        $zip->close();

        [$header, $rows] = XlsxReader::read($this->file);
        $this->assertSame(['Client', 'Due date', '', 'Amount'], $header, 'the first visible sheet; rich text joined, phonetic hints left out');
        $this->assertSame([['Ben Ali', '2026-12-31', '', '1234.5', '2025-12-31 12:00']], $rows, 'built-in and custom date formats; a currency format is not a date');
        $this->assertSame([[], []], XlsxReader::read(__FILE__), 'not a workbook');
    }
}
