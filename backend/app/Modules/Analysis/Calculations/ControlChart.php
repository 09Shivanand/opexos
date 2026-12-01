<?php

namespace App\Modules\Analysis\Calculations;

/**
 * Individuals (I-MR) chart: centre line x̄, limits x̄ ± 2.66 · MR̄ (i.e. ±3σ with σ = MR̄/1.128).
 */
final class ControlChart
{
    /**
     * @param  list<float|int>  $series  in time order
     * @return array{mean: float|null, mr_bar: float|null, ucl: float|null, lcl: float|null, out_of_control: list<int>}
     */
    public static function individuals(array $series): array
    {
        $n = count($series);
        if ($n < 2) {
            return ['mean' => $n ? (float) $series[0] : null, 'mr_bar' => null, 'ucl' => null, 'lcl' => null, 'out_of_control' => []];
        }
        $mean = array_sum($series) / $n;
        $mr = [];
        for ($i = 1; $i < $n; $i++) {
            $mr[] = abs($series[$i] - $series[$i - 1]);
        }
        $mrBar = array_sum($mr) / count($mr);
        $ucl = $mean + 2.66 * $mrBar;
        $lcl = max(0.0, $mean - 2.66 * $mrBar);

        $out = [];
        foreach ($series as $i => $v) {
            if ($v > $ucl || $v < $lcl) {
                $out[] = $i;
            }
        }

        return ['mean' => $mean, 'mr_bar' => $mrBar, 'ucl' => $ucl, 'lcl' => $lcl, 'out_of_control' => $out];
    }
}
