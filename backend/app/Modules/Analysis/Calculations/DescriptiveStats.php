<?php

namespace App\Modules\Analysis\Calculations;

/**
 * Descriptive statistics of a sample. Sample standard deviation (n − 1). Percentiles use
 * linear interpolation between closest ranks (the "R-7" definition used by spreadsheets).
 */
final class DescriptiveStats
{
    /**
     * @param  list<float|int>  $values
     * @return array{n: int, sum: float, mean: float|null, median: float|null, min: float|null, max: float|null, range: float|null, sd: float|null, cv: float|null, p10: float|null, p85: float|null, p90: float|null}
     */
    public static function of(array $values): array
    {
        $n = count($values);
        if ($n === 0) {
            return ['n' => 0, 'sum' => 0.0, 'mean' => null, 'median' => null, 'min' => null, 'max' => null, 'range' => null, 'sd' => null, 'cv' => null, 'p10' => null, 'p85' => null, 'p90' => null];
        }
        $values = array_map('floatval', $values);
        sort($values);
        $sum = array_sum($values);
        $mean = $sum / $n;
        $sd = $n > 1 ? sqrt(array_sum(array_map(fn ($v) => ($v - $mean) ** 2, $values)) / ($n - 1)) : null;

        return [
            'n' => $n,
            'sum' => $sum,
            'mean' => $mean,
            'median' => self::percentileSorted($values, 50),
            'min' => $values[0],
            'max' => $values[$n - 1],
            'range' => $values[$n - 1] - $values[0],
            'sd' => $sd,
            'cv' => $sd !== null && $mean != 0.0 ? $sd / $mean : null,
            'p10' => self::percentileSorted($values, 10),
            'p85' => self::percentileSorted($values, 85),
            'p90' => self::percentileSorted($values, 90),
        ];
    }

    /** @param list<float> $sorted ascending */
    public static function percentileSorted(array $sorted, float $p): float
    {
        $n = count($sorted);
        if ($n === 1) {
            return $sorted[0];
        }
        $rank = ($p / 100) * ($n - 1);
        $lo = (int) floor($rank);
        $hi = (int) ceil($rank);

        return $sorted[$lo] + ($sorted[$hi] - $sorted[$lo]) * ($rank - $lo);
    }
}
