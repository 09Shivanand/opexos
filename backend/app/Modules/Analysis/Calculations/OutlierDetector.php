<?php

namespace App\Modules\Analysis\Calculations;

/**
 * Flags outliers; never removes them. Tukey fences: below Q1 − k·IQR or above Q3 + k·IQR.
 */
final class OutlierDetector
{
    /**
     * @param  array<string, float|int>  $values  id => value
     * @return array{lower_fence: float|null, upper_fence: float|null, q1: float|null, q3: float|null, outliers: array<string, string>}
     */
    public static function tukey(array $values, float $k = 1.5): array
    {
        if (count($values) < 4) {
            return ['lower_fence' => null, 'upper_fence' => null, 'q1' => null, 'q3' => null, 'outliers' => []];
        }
        $sorted = array_map('floatval', array_values($values));
        sort($sorted);
        $q1 = DescriptiveStats::percentileSorted($sorted, 25);
        $q3 = DescriptiveStats::percentileSorted($sorted, 75);
        $iqr = $q3 - $q1;
        $lo = $q1 - $k * $iqr;
        $hi = $q3 + $k * $iqr;

        $out = [];
        foreach ($values as $id => $v) {
            if ($v < $lo) {
                $out[(string) $id] = 'low';
            } elseif ($v > $hi) {
                $out[(string) $id] = 'high';
            }
        }

        return ['lower_fence' => $lo, 'upper_fence' => $hi, 'q1' => $q1, 'q3' => $q3, 'outliers' => $out];
    }
}
