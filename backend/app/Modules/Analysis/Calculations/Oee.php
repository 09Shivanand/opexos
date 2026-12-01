<?php

namespace App\Modules\Analysis\Calculations;

/**
 * Overall Equipment Effectiveness — pure calculation (Nakajima, with the six big losses).
 *
 *  observed time              all time recorded on the equipment state timeline
 *  − planned stops, no demand = planned production time (PPT)
 *  − breakdowns, setups       = run time                      availability = run time ÷ PPT
 *  ideal time for the output  = ideal cycle time × total units performance  = ideal time ÷ run time
 *  good units ÷ total units                                   quality      = good ÷ total
 *  OEE = availability × performance × quality = ideal cycle time × good units ÷ PPT
 *
 * Loss waterfall (seconds, sums back to observed time):
 *  planned stops · breakdowns · setups (availability) · minor stops · reduced speed (performance)
 *  · defects (ideal time of rejected units, quality) · fully productive time (ideal time of good units).
 * Reduced speed is whatever run time is left after minor stops and the ideal time of the output;
 * it is not clamped, so a negative value shows an ideal cycle time that is slower than reality.
 *
 * Unclassified time (no state) is reported separately and counted as running — the analyst
 * sees how much of the timeline is still unexplained.
 */
final class Oee
{
    public const STATES = ['running', 'minor_stop', 'breakdown', 'setup', 'planned_stop', 'no_demand'];

    /**
     * @param  array<string, float>  $stateSeconds  seconds per state (keys from STATES, plus 'unclassified')
     * @return array<string, mixed>
     */
    public static function compute(array $stateSeconds, float $goodUnits, float $rejectUnits, ?float $idealCycleS): array
    {
        $t = fn (string $k) => max(0.0, (float) ($stateSeconds[$k] ?? 0));
        $observed = array_sum(array_map(fn ($k) => $t($k), [...self::STATES, 'unclassified']));
        $planned = $t('planned_stop') + $t('no_demand');
        $ppt = $observed - $planned;
        $availabilityLoss = $t('breakdown') + $t('setup');
        $run = $ppt - $availabilityLoss;
        $total = max(0.0, $goodUnits) + max(0.0, $rejectUnits);

        $availability = $ppt > 0 ? $run / $ppt : null;
        $idealTotal = $idealCycleS !== null ? $idealCycleS * $total : null;
        $performance = $idealTotal !== null && $run > 0 ? $idealTotal / $run : null;
        $quality = $total > 0 ? $goodUnits / $total : null;
        $oee = $availability !== null && $performance !== null && $quality !== null ? $availability * $performance * $quality : null;

        $losses = null;
        if ($idealCycleS !== null) {
            $defects = $idealCycleS * max(0.0, $rejectUnits);
            $productive = $idealCycleS * max(0.0, $goodUnits);
            $losses = [
                'planned_stops_s' => round($planned, 2),
                'breakdowns_s' => round($t('breakdown'), 2),
                'setups_s' => round($t('setup'), 2),
                'minor_stops_s' => round($t('minor_stop'), 2),
                'reduced_speed_s' => round($run - $t('minor_stop') - $idealTotal, 2),
                'defects_s' => round($defects, 2),
                'fully_productive_s' => round($productive, 2),
            ];
        }

        $r = fn (?float $x, int $d = 4) => $x === null ? null : round($x, $d);

        return [
            'observed_s' => round($observed, 2),
            'planned_production_s' => round($ppt, 2),
            'run_s' => round($run, 2),
            'unclassified_s' => round($t('unclassified'), 2),
            'units' => ['good' => $goodUnits, 'reject' => $rejectUnits, 'total' => $total],
            'ideal_cycle_s' => $idealCycleS,
            'availability' => $r($availability),
            'performance' => $r($performance),
            'quality' => $r($quality),
            'oee' => $r($oee),
            // TEEP: OEE over all observed time, planned stops included (utilisation of calendar time).
            'teep' => $oee !== null && $observed > 0 ? round($oee * $ppt / $observed, 4) : null,
            'performance_above_one' => $performance !== null && $performance > 1.0 + 1e-9,
            'losses' => $losses,
        ];
    }

    /**
     * Reliability from the breakdown events: MTTR = mean breakdown duration, MTBF = run time ÷ breakdowns.
     *
     * @param  list<float>  $breakdownDurations  seconds
     * @return array{breakdowns: int, mttr_s: ?float, mtbf_s: ?float}
     */
    public static function reliability(array $breakdownDurations, float $runS): array
    {
        $n = count($breakdownDurations);

        return [
            'breakdowns' => $n,
            'mttr_s' => $n ? round(array_sum($breakdownDurations) / $n, 2) : null,
            'mtbf_s' => $n ? round($runS / $n, 2) : null,
        ];
    }

    /** Ideal cycle time from either the seconds per unit or the ideal (rated) rate per hour. */
    public static function idealCycle(?float $idealCycleS, ?float $idealRatePerHour): ?float
    {
        if ($idealCycleS) {
            return $idealCycleS;
        }

        return $idealRatePerHour ? 3600 / $idealRatePerHour : null;
    }
}
