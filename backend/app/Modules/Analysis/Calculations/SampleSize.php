<?php

namespace App\Modules\Analysis\Calculations;

/**
 * How many observations a time study needs: n' = (z · s / (a · x̄))² for a relative accuracy
 * ±a at the chosen confidence. Work sampling: n = z² · p(1 − p) / e² for absolute error e.
 */
final class SampleSize
{
    public const Z = ['0.9' => 1.6449, '0.95' => 1.9600, '0.99' => 2.5758];

    public static function z(float $confidence): float
    {
        return self::Z[rtrim(rtrim(number_format($confidence, 2, '.', ''), '0'), '.')] ?? 1.96;
    }

    /** @return array{required: int|null, have: int, more_needed: int|null, enough: bool|null} */
    public static function forMean(int $n, ?float $mean, ?float $sd, float $accuracy, float $confidence): array
    {
        if ($n < 2 || $mean === null || $sd === null || $mean <= 0) {
            return ['required' => null, 'have' => $n, 'more_needed' => null, 'enough' => null];
        }
        $required = (int) ceil((self::z($confidence) * $sd / ($accuracy * $mean)) ** 2);
        $required = max($required, 2);

        return ['required' => $required, 'have' => $n, 'more_needed' => max(0, $required - $n), 'enough' => $n >= $required];
    }

    public static function forProportion(float $p, float $absoluteError, float $confidence): int
    {
        $p = min(max($p, 0.01), 0.99);

        return (int) ceil(self::z($confidence) ** 2 * $p * (1 - $p) / ($absoluteError ** 2));
    }
}
