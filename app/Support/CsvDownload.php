<?php

namespace App\Support;

use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The one way this app sends a CSV file.
 *
 * Cells hold text people typed, and spreadsheets run a cell that starts like a
 * formula, so such cells are prefixed with an apostrophe (OWASP CSV injection).
 */
final class CsvDownload
{
    private const FORMULA_STARTS = ['=', '+', '-', '@', "\t", "\r"];

    /**
     * @param  list<string>  $header
     * @param  iterable<array<int, mixed>>  $rows
     */
    public static function make(string $filename, array $header, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($header, $rows): void {
            $handle = fopen('php://output', 'w');

            fputcsv($handle, $header);

            foreach ($rows as $row) {
                fputcsv($handle, array_map(self::cell(...), $row));
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public static function cell(mixed $value): string
    {
        $text = (string) $value;

        if ($text === '' || is_numeric($text) || ! in_array($text[0], self::FORMULA_STARTS, true)) {
            return $text;
        }

        return "'".$text;
    }
}
