<?php

namespace App\Support\Csv;

/**
 * Writes CSV that spreadsheet programs open as data. A cell typed by a person that starts
 * with = + - @ (or a tab / carriage return) would otherwise run as a formula in Excel or
 * Sheets (CSV injection, OWASP). Such cells get a leading apostrophe; plain numbers,
 * including negative ones, are left alone.
 */
final class SafeCsv
{
    /** @param resource $handle @param array<int, mixed> $row */
    public static function put($handle, array $row): void
    {
        fputcsv($handle, array_map(self::cell(...), $row), ',', '"', '');
    }

    public static function cell(mixed $value): mixed
    {
        if (! is_string($value) || $value === '' || is_numeric($value)) {
            return $value;
        }

        return in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$value : $value;
    }
}
