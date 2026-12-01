<?php

namespace App\Modules\Reporting\Renderers;

use Carbon\CarbonImmutable;

/** Display formatting of typed table cells (PDF). XLSX keeps the raw numbers. */
final class Formatter
{
    public static function cell(mixed $value, string $format): string
    {
        if ($value === null || $value === '') {
            return '–';
        }
        if (! is_numeric($value) && ! in_array($format, ['date', 'datetime'], true)) {
            return (string) $value;
        }

        return match (true) {
            $format === 'integer' => number_format((float) $value, 0),
            str_starts_with($format, 'number:') => number_format((float) $value, (int) substr($format, 7)),
            str_starts_with($format, 'percent:') => number_format((float) $value * 100, (int) substr($format, 8)).' %',
            $format === 'seconds' => number_format((float) $value, 1),
            $format === 'date' => CarbonImmutable::parse($value)->format('j M Y'),
            $format === 'datetime' => CarbonImmutable::parse($value)->format('j M H:i:s'),
            default => is_float($value) ? number_format($value, 2) : (string) $value,
        };
    }

    public static function numeric(string $format): bool
    {
        return $format === 'integer' || $format === 'seconds' || str_starts_with($format, 'number:') || str_starts_with($format, 'percent:');
    }
}
