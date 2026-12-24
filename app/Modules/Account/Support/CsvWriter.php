<?php

namespace App\Modules\Account\Support;

use RuntimeException;

/**
 * Writes CSV text (UTF-8 with a BOM, comma separated) that is safe to open in a spreadsheet.
 */
final class CsvWriter
{
    private const BOM = "\xEF\xBB\xBF";

    /**
     * Build the CSV text for a header and rows.
     *
     * @param  list<string>  $header  Column names
     * @param  iterable<list<int|float|string|bool|null>>  $rows  One list of cells per row
     */
    public static function write(array $header, iterable $rows): string
    {
        $stream = fopen('php://temp', 'r+') ?: throw new RuntimeException('Could not open a temporary stream.');
        fputcsv($stream, $header, ',', '"', '');

        foreach ($rows as $row) {
            fputcsv($stream, array_map(self::cell(...), $row), ',', '"', '');
        }

        rewind($stream);
        $csv = stream_get_contents($stream);
        fclose($stream);

        return self::BOM.$csv;
    }

    /**
     * Turn one cell into text; text that a spreadsheet could read as a formula gets a leading apostrophe.
     * Numbers (including numeric strings from decimal columns) are never prefixed.
     */
    public static function cell(int|float|string|bool|null $value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        if (preg_match('/^-?\d+(\.\d+)?$/', $value) === 1) {
            return $value;
        }

        return $value !== '' && str_contains("=+-@\t\r", $value[0]) ? "'".$value : $value;
    }
}
