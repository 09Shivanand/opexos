<?php

namespace App\Modules\Analysis\Calculations;

/**
 * Line balancing against takt — pure calculation.
 *
 *  takt              = available time ÷ demand            (the pace the customer needs)
 *  station load      = Σ task times assigned to the station
 *  cycle time        = the largest station load           (the line can go no faster)
 *  balance efficiency= Σ task times ÷ (stations × cycle time)
 *  balance delay     = 1 − efficiency                     (idle share built into the line)
 *  smoothness index  = √ Σ (cycle time − load)²           (0 = perfectly even)
 *  minimum stations  = ⌈ Σ task times ÷ takt ⌉            (theoretical lower bound)
 *
 * The proposal uses the largest-candidate rule: open a station, repeatedly add the longest
 * task whose predecessors are already placed and that still fits under takt; when nothing
 * fits, open the next station. Precedence is either the element order (each task follows the
 * previous one — the safe default when the work sequence is fixed), free, or an explicit map.
 * A task longer than takt cannot be balanced; it is placed alone and flagged.
 */
final class LineBalance
{
    /**
     * @param  list<array{key: string, code: ?string, name: string, time_s: float, station: ?string, order: int}>  $tasks
     * @param  list<array{code: string, name: string}>  $stations  in line order
     * @param  array<string, list<string>>|null  $precedence  key => predecessor keys; null with $mode
     * @return array<string, mixed>
     */
    public static function compute(array $tasks, array $stations, ?float $taktS, string $mode = 'sequence', ?array $precedence = null): array
    {
        usort($tasks, fn ($a, $b) => $a['order'] <=> $b['order']);
        $total = array_sum(array_map(fn ($t) => max(0.0, (float) $t['time_s']), $tasks));
        $codes = array_column($stations, 'code');

        $current = [];
        foreach ($stations as $s) {
            $current[$s['code']] = ['code' => $s['code'], 'name' => $s['name'], 'tasks' => [], 'load_s' => 0.0];
        }
        $unassigned = [];
        foreach ($tasks as $t) {
            if ($t['station'] !== null && isset($current[$t['station']])) {
                $current[$t['station']]['tasks'][] = self::taskOut($t);
                $current[$t['station']]['load_s'] += (float) $t['time_s'];
            } else {
                $unassigned[] = self::taskOut($t);
            }
        }
        $currentStations = self::describe(array_values($current), $taktS);
        $currentMetrics = self::metrics($currentStations, $taktS);

        $preds = self::predecessors($tasks, $mode, $precedence);
        $proposal = $taktS ? self::largestCandidate($tasks, $taktS, $preds) : null;

        return [
            'takt_s' => $taktS !== null ? round($taktS, 2) : null,
            'work_content_s' => round($total, 2),
            'min_stations' => $taktS ? (int) ceil($total / $taktS - 1e-9) : null,
            'stations' => $currentStations,
            'unassigned' => $unassigned,
            'current' => $currentMetrics,
            'proposal' => $proposal !== null ? ['stations' => $described = self::describe($proposal['stations'], $taktS), 'metrics' => self::metrics($described, $taktS), 'unplaced' => $proposal['unplaced']] : null,
            'precedence_mode' => $mode,
            'station_codes' => $codes,
        ];
    }

    /** @return array<string, mixed> */
    private static function taskOut(array $t): array
    {
        return ['key' => $t['key'], 'code' => $t['code'], 'name' => $t['name'], 'time_s' => round((float) $t['time_s'], 2)];
    }

    /**
     * @param  list<array{code: string, name: string, tasks: list<array<string, mixed>>, load_s: float}>  $stations
     * @return list<array<string, mixed>>
     */
    private static function describe(array $stations, ?float $taktS): array
    {
        return array_map(fn ($s) => $s + [
            'utilisation' => $taktS ? round($s['load_s'] / $taktS, 4) : null,
            'over_takt' => $taktS !== null && $s['load_s'] > $taktS + 1e-9,
            'idle_s' => $taktS !== null ? round(max(0.0, $taktS - $s['load_s']), 2) : null,
        ], array_map(fn ($s) => array_replace($s, ['load_s' => round($s['load_s'], 2)]), $stations));
    }

    /**
     * @param  list<array<string, mixed>>  $stations
     * @return array<string, mixed>
     */
    public static function metrics(array $stations, ?float $taktS): array
    {
        $loaded = array_values(array_filter($stations, fn ($s) => $s['load_s'] > 0));
        $n = count($loaded);
        if ($n === 0) {
            return ['stations' => 0, 'cycle_time_s' => null, 'bottleneck' => null, 'efficiency' => null, 'balance_delay' => null, 'smoothness_index' => null, 'capacity_per_hour' => null, 'meets_takt' => null];
        }
        $loads = array_column($loaded, 'load_s');
        $max = max($loads);
        $sum = array_sum($loads);
        $bottleneck = $loaded[array_search($max, $loads, true)]['code'];
        $eff = $max > 0 ? $sum / ($n * $max) : null;

        return [
            'stations' => $n,
            'cycle_time_s' => round($max, 2),
            'bottleneck' => $bottleneck,
            'efficiency' => $eff !== null ? round($eff, 4) : null,
            'balance_delay' => $eff !== null ? round(1 - $eff, 4) : null,
            'smoothness_index' => round(sqrt(array_sum(array_map(fn ($l) => ($max - $l) ** 2, $loads))), 2),
            'capacity_per_hour' => $max > 0 ? round(3600 / $max, 2) : null,
            'meets_takt' => $taktS !== null ? $max <= $taktS + 1e-9 : null,
        ];
    }

    /** @return array<string, list<string>> */
    private static function predecessors(array $tasks, string $mode, ?array $precedence): array
    {
        $keys = array_column($tasks, 'key');
        $preds = array_fill_keys($keys, []);
        if ($mode === 'sequence') {
            foreach ($keys as $i => $k) {
                $preds[$k] = $i > 0 ? [$keys[$i - 1]] : [];
            }
        } elseif ($mode === 'custom' && $precedence) {
            foreach ($precedence as $k => $list) {
                if (isset($preds[$k])) {
                    $preds[$k] = array_values(array_intersect((array) $list, $keys));
                }
            }
        }

        return $preds;
    }

    /**
     * @param  array<string, list<string>>  $preds
     * @return array{stations: list<array{code: string, name: string, tasks: list<array<string, mixed>>, load_s: float}>, unplaced: list<string>}
     */
    private static function largestCandidate(array $tasks, float $takt, array $preds): array
    {
        $byKey = [];
        foreach ($tasks as $t) {
            $byKey[$t['key']] = $t;
        }
        $placed = [];
        $stations = [];
        $guard = 0;
        while (count($placed) < count($byKey) && $guard++ < 10_000) {
            $station = ['code' => 'P'.(count($stations) + 1), 'name' => 'Proposed station '.(count($stations) + 1), 'tasks' => [], 'load_s' => 0.0];
            while (true) {
                $ready = array_filter($byKey, fn ($t) => ! isset($placed[$t['key']]) && ! array_diff($preds[$t['key']] ?? [], array_keys($placed)));
                if (! $ready) {
                    break;
                }
                $fits = array_filter($ready, fn ($t) => $station['load_s'] + (float) $t['time_s'] <= $takt + 1e-9);
                if (! $fits) {
                    if ($station['tasks'] === []) {
                        // Longer than takt on its own: place it alone, flagged by over_takt.
                        $fits = [array_reduce($ready, fn ($c, $t) => $c === null || $t['time_s'] > $c['time_s'] ? $t : $c)];
                    } else {
                        break;
                    }
                }
                usort($fits, fn ($a, $b) => [$b['time_s'], $a['order']] <=> [$a['time_s'], $b['order']]);
                $pick = $fits[0];
                $station['tasks'][] = self::taskOut($pick);
                $station['load_s'] += (float) $pick['time_s'];
                $placed[$pick['key']] = true;
                if ($station['load_s'] > $takt + 1e-9) {
                    break;
                }
            }
            if ($station['tasks'] === []) {
                break;   // nothing can start: a precedence cycle; reported as unplaced
            }
            $stations[] = $station;
        }

        return ['stations' => $stations, 'unplaced' => array_values(array_diff(array_keys($byKey), array_keys($placed)))];
    }

    /** Takt from available time and demand, or from demand per hour. */
    public static function takt(?float $availableMinutes, ?float $demandPerPeriod, ?float $demandPerHour): ?float
    {
        if ($availableMinutes && $demandPerPeriod) {
            return $availableMinutes * 60 / $demandPerPeriod;
        }

        return $demandPerHour ? 3600 / $demandPerHour : null;
    }
}
