<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Import;

use Symfony\Component\HttpFoundation\Response;

/**
 * Small CSV files for spreadsheets (UTF-8 with a BOM so that Excel reads accents): the empty import template, the
 * rejected lines.
 *
 * @internal
 */
final class CsvWriter
{
    /** @param list<list<string>> $rows */
    public static function write(array $rows, string $delimiter = ','): string
    {
        $out = fopen('php://temp', 'r+');
        if ($out === false) {
            throw new \RuntimeException('Cannot write the CSV.');
        }
        foreach ($rows as $row) {
            fputcsv($out, $row, $delimiter, escape: '');
        }
        rewind($out);
        $csv = "\u{FEFF}" . stream_get_contents($out);
        fclose($out);

        return $csv;
    }

    public static function download(string $content, string $filename, string $type = 'text/csv'): Response
    {
        return new Response($content, Response::HTTP_OK, [
            'Content-Type' => $type . '; charset=UTF-8',
            'Content-Disposition' => \sprintf('attachment; filename="%s"', $filename),
        ]);
    }
}
