<?php

namespace App\Modules\Analysis\Services;

use App\Modules\Analysis\Calculations\LineBalance;

/**
 * Line balancing study analysis. The elements are the line's tasks; their time per unit comes
 * from the time study the capture produces (standard time by default, or the observed mean),
 * multiplied by how often the task occurs per cycle. Settings:
 *
 *   stations                       [{ code, name }] in line order
 *   element_stations               { element key: station code }  (today's assignment)
 *   available_minutes_per_period   with demand_per_period gives takt; else demand_per_hour
 *   demand_per_period / demand_per_hour
 *   precedence_mode                sequence (element order) | free | custom
 *   precedence                     { element key: [predecessor keys] } for custom
 *   time_basis                     standard | observed
 */
final class LineBalanceStudyAnalysis
{
    public function __construct(private readonly StudyAnalysisService $service) {}

    /** @return array<string, mixed> */
    public function analyse(StudyDataset $data): array
    {
        if ($data->study->method !== 'line_balancing') {
            return ['applicable' => false, 'reason' => 'Line balance analysis applies to the Line Balancing methodology.'];
        }

        $basis = (string) $data->setting('time_basis', 'standard');
        $time = $this->service->time($data);
        $cycles = [];
        foreach ($data->rows as $r) {
            if ($r['cycle_no'] !== null) {
                $cycles[$r['observer_id'].'#'.$r['cycle_no']] = true;
            }
        }
        $cycleCount = count($cycles);
        $assign = (array) $data->setting('element_stations', []);
        $stations = array_values(array_filter((array) $data->setting('stations', []), fn ($s) => isset($s['code'])));

        $tasks = [];
        $missing = [];
        foreach ($time['elements'] as $e) {
            $key = $e['element']['key'];
            if ($data->elements[$key]['order'] >= 10_000) {
                continue;   // no longer in scope
            }
            $per = $basis === 'observed' ? $e['stats']['mean_s'] : ($e['standard_time']['standard_s'] ?? $e['stats']['mean_s']);
            $frequency = $cycleCount ? max(1.0, $e['stats']['n'] / $cycleCount) : 1.0;
            $tasks[] = [
                'key' => $key, 'code' => $e['element']['code'], 'name' => $e['element']['name'],
                'time_s' => round((float) $per * $frequency, 3), 'station' => isset($assign[$key]) ? (string) $assign[$key] : null,
                'order' => $data->elements[$key]['order'], 'frequency' => round($frequency, 3), 'n' => $e['stats']['n'],
            ];
        }
        // A heading whose sub-tasks are timed (an activity above its tasks) is not a missing task.
        $observedNodes = array_filter(array_map(fn ($t) => $data->elements[$t['key']]['process_node_id'], $tasks));
        $headings = $observedNodes ? array_flip(\App\Modules\Process\Models\ProcessNode::query()->whereIn('id', $observedNodes)->whereNotNull('parent_id')->distinct()->pluck('parent_id')->all()) : [];
        foreach ($data->elements as $key => $el) {
            if ($el['order'] < 10_000 && ! in_array($key, array_column($tasks, 'key'), true) && ! isset($headings[$el['process_node_id'] ?? ''])) {
                $missing[] = $data->elementRef($key);
            }
        }

        $demandPerHour = $data->setting('demand_per_hour');
        $takt = LineBalance::takt(self::num($data->setting('available_minutes_per_period')), self::num($data->setting('demand_per_period')), self::num($demandPerHour));
        $mode = (string) $data->setting('precedence_mode', 'sequence');
        $result = LineBalance::compute($tasks, $stations, $takt, $mode, (array) $data->setting('precedence', []));

        $notes = [];
        if ($takt === null) {
            $notes[] = 'Set the available time and demand (or demand per hour) to get takt and a proposed balance.';
        }
        if (! $stations) {
            $notes[] = 'No stations defined yet: add the line\'s stations and assign each task to see today\'s balance.';
        } elseif ($result['unassigned']) {
            $notes[] = count($result['unassigned']).' task(s) are not assigned to a station and are left out of today\'s station loads.';
        }
        if ($missing) {
            $notes[] = count($missing).' task(s) in scope have no observations yet, so their time is unknown and they are left out.';
        }
        if (($result['proposal']['unplaced'] ?? []) !== []) {
            $notes[] = 'The precedence contains a loop; '.count($result['proposal']['unplaced']).' task(s) could not be placed.';
        }
        foreach ($tasks as $t) {
            if ($takt !== null && $t['time_s'] > $takt) {
                $notes[] = ($t['code'] ?? $t['name']).' alone takes longer than takt ('.$t['time_s'].' s vs '.round($takt, 2).' s): split the task, add a parallel station or reduce its time.';
            }
        }

        return [
            'applicable' => true,
            'time_basis' => $basis,
            'cycles_observed' => $cycleCount,
            'demand' => [
                'available_minutes_per_period' => self::num($data->setting('available_minutes_per_period')),
                'demand_per_period' => self::num($data->setting('demand_per_period')),
                'demand_per_hour' => self::num($demandPerHour),
            ],
            'tasks' => array_map(fn ($t) => ['key' => $t['key'], 'code' => $t['code'], 'name' => $t['name'], 'time_s' => $t['time_s'], 'frequency' => $t['frequency'], 'n' => $t['n'], 'station' => $t['station']], $tasks),
            'not_observed' => $missing,
            'notes' => $notes,
        ] + $result;
    }

    private static function num(mixed $v): ?float
    {
        return $v !== null && $v !== '' ? (float) $v : null;
    }
}
