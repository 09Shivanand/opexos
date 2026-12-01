<?php

namespace App\Modules\Analysis\Services;

use App\Modules\Analysis\Calculations\Oee;
use App\Modules\Configuration\Models\ClassificationScheme;
use Carbon\CarbonImmutable;

/**
 * OEE study analysis. Two kinds of observation on the equipment being studied:
 *  - state segments: a duration classified with an equipment state (running, minor stop,
 *    breakdown, setup, planned stop, no demand) and, for stops, optionally a delay reason;
 *  - production counts: `quantity` = good units, `reject_quantity` = rejected units.
 * Settings: ideal_cycle_time_s or ideal_rate_per_hour (the rated speed), oee_target.
 * Results are given for the whole study and per equipment and per shift.
 */
final class OeeStudyAnalysis
{
    private const STOPS = ['breakdown', 'minor_stop', 'setup'];

    public function __construct(private readonly StudyAnalysisService $service) {}

    /** @return array<string, mixed> */
    public function analyse(StudyDataset $data): array
    {
        if ($data->study->method !== 'oee') {
            return ['applicable' => false, 'reason' => 'OEE analysis applies to the OEE methodology.'];
        }
        $ideal = Oee::idealCycle(self::num($data->setting('ideal_cycle_time_s')), self::num($data->setting('ideal_rate_per_hour')));
        $target = self::num($data->setting('oee_target')) ?? 0.85;

        $rows = array_map(fn ($r) => $r + ['state' => self::state($r)], $data->rows);
        $all = $this->figures($rows, $ideal);

        $groups = function (string $col, string $dimension) use ($rows, $ideal) {
            $by = [];
            foreach ($rows as $r) {
                $by[$r[$col] ?? 'none'][] = $r;
            }
            $out = [];
            foreach ($by as $id => $list) {
                $f = $this->figures($list, $ideal);
                $out[] = ['id' => $id === 'none' ? null : $id, 'label' => $this->service->label($dimension, $id === 'none' ? null : $id)] + array_intersect_key($f, array_flip(['observed_s', 'availability', 'performance', 'quality', 'oee', 'units', 'reliability']));
            }
            usort($out, fn ($a, $b) => strcmp($a['label'], $b['label']));

            return $out;
        };

        // Where the stop time goes, by recorded reason.
        $reasons = [];
        $stopTotal = 0.0;
        foreach ($rows as $r) {
            if (! in_array($r['state'], self::STOPS, true) || $r['duration_ms'] <= 0) {
                continue;
            }
            $reason = $r['classes'][ClassificationScheme::DELAY_REASON] ?? null;
            $key = $r['state'].'|'.($reason['value_id'] ?? '-');
            $reasons[$key] ??= ['state' => $r['state'], 'value_id' => $reason['value_id'] ?? null, 'label' => $reason['label'] ?? 'No reason recorded', 'count' => 0, 'time_s' => 0.0];
            $reasons[$key]['count']++;
            $reasons[$key]['time_s'] += $r['duration_ms'] / 1000;
            $stopTotal += $r['duration_ms'] / 1000;
        }
        $reasons = array_values($reasons);
        usort($reasons, fn ($a, $b) => $b['time_s'] <=> $a['time_s']);
        $cum = 0.0;
        foreach ($reasons as &$x) {
            $x['time_s'] = round($x['time_s'], 2);
            $x['share'] = $stopTotal > 0 ? round($x['time_s'] / $stopTotal, 4) : null;
            $cum += $x['share'] ?? 0;
            $x['cumulative_share'] = round($cum, 4);
        }
        unset($x);

        // The state timeline (for the Gantt strip), newest 2 000 segments.
        $segments = array_values(array_filter($rows, fn ($r) => $r['duration_ms'] > 0));
        usort($segments, fn ($a, $b) => strcmp($a['started_at'], $b['started_at']));
        $timeline = array_map(fn ($r) => [
            'observation_id' => $r['id'], 'equipment_id' => $r['equipment_id'], 'state' => $r['state'] ?? 'unclassified',
            'started_at' => CarbonImmutable::parse($r['started_at'])->toIso8601String(), 'duration_s' => StudyAnalysisService::s($r['duration_ms']),
            'reason' => $r['classes'][ClassificationScheme::DELAY_REASON]['label'] ?? null,
        ], array_slice($segments, -2000));

        $notes = [];
        if ($ideal === null) {
            $notes[] = 'Set the ideal cycle time (or the rated speed per hour) to get performance, OEE and the loss waterfall; availability and quality do not need it.';
        }
        if ($all['units']['total'] == 0) {
            $notes[] = 'No production count recorded yet: record good and rejected units to get performance and quality.';
        }
        if ($all['unclassified_s'] > 0) {
            $notes[] = StudyAnalysisService::s($all['unclassified_s'] * 1000).' s of the timeline has no equipment state and is counted as running.';
        }
        if ($all['performance_above_one']) {
            $notes[] = 'Performance is above 100 %: the ideal cycle time is slower than the equipment actually ran. Check the rated speed.';
        }

        return [
            'applicable' => true,
            'target' => $target,
            'meets_target' => $all['oee'] !== null ? $all['oee'] >= $target : null,
            'unit' => collect($rows)->pluck('unit')->filter()->first(),
            'by_equipment' => $groups('equipment_id', 'equipment'),
            'by_shift' => $groups('shift_id', 'shift'),
            'stop_reasons' => $reasons,
            'timeline' => $timeline,
            'notes' => $notes,
        ] + $all;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    private function figures(array $rows, ?float $ideal): array
    {
        $seconds = array_fill_keys([...Oee::STATES, 'unclassified'], 0.0);
        $good = 0.0;
        $reject = 0.0;
        $breakdowns = [];
        foreach ($rows as $r) {
            $s = $r['duration_ms'] / 1000;
            if ($s > 0) {
                $seconds[$r['state'] ?? 'unclassified'] += $s;
                if ($r['state'] === 'breakdown') {
                    $breakdowns[] = $s;
                }
            }
            $good += (float) ($r['quantity'] ?? 0);
            $reject += (float) ($r['reject_quantity'] ?? 0);
        }
        $f = Oee::compute($seconds, $good, $reject, $ideal);

        return $f + [
            'state_seconds' => array_map(fn ($v) => round($v, 2), $seconds),
            'reliability' => Oee::reliability($breakdowns, $f['run_s']),
        ];
    }

    private static function state(array $row): ?string
    {
        // The equipment-state scheme decides; another scheme's semantic (a delay reason "changeover" = setup) only fills a gap.
        $own = $row['classes'][ClassificationScheme::EQUIPMENT_STATE]['semantic'] ?? null;
        if (in_array($own, Oee::STATES, true)) {
            return $own;
        }
        $c = StudyDataset::hasSemantic($row, Oee::STATES);

        return $c['semantic'] ?? null;
    }

    private static function num(mixed $v): ?float
    {
        return $v !== null && $v !== '' ? (float) $v : null;
    }
}
