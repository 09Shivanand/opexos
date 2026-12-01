<?php

namespace App\Modules\Analysis\Patterns;

/** Number formatting shared by detectors, so statements and figures agree exactly. */
final class Fmt
{
    public static function pct(float $share): float
    {
        return round($share * 100, 1);
    }

    public static function s(float $seconds): float
    {
        return round($seconds, 1);
    }

    public static function name(array $element): string
    {
        return trim(($element['code'] ? $element['code'].' ' : '').$element['name']);
    }
}
