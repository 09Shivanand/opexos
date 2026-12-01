<?php

namespace App\Modules\Analysis\Calculations;

/** Work-sampling proportions with Wilson score confidence intervals. */
final class ProportionStats
{
    /** @return array{p: float|null, low: float|null, high: float|null} */
    public static function wilson(int $successes, int $n, float $confidence = 0.95): array
    {
        if ($n === 0) {
            return ['p' => null, 'low' => null, 'high' => null];
        }
        $z = SampleSize::z($confidence);
        $p = $successes / $n;
        $den = 1 + $z ** 2 / $n;
        $centre = ($p + $z ** 2 / (2 * $n)) / $den;
        $half = $z * sqrt($p * (1 - $p) / $n + $z ** 2 / (4 * $n ** 2)) / $den;

        return ['p' => $p, 'low' => max(0.0, $centre - $half), 'high' => min(1.0, $centre + $half)];
    }
}
