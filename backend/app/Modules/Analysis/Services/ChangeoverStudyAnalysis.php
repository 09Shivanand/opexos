<?php

namespace App\Modules\Analysis\Services;

use App\Modules\Analysis\Calculations\DescriptiveStats;
use App\Modules\Analysis\Calculations\Smed;

/**
 * SMED study analysis. Each changeover is one cycle (observer + cycle number); every setup
 * element is timed inside it. The analyst records, per element, whether it is internal
 * (machine stopped) or external (machine running) today, and the proposed action. Settings:
 *
 *   smed_elements           { element key: { type, action, reduction_pct, note } }
 *   changeovers_per_year    to turn the saving per changeover into machine hours per year
 *   downtime_cost_per_hour  optional value of one machine hour
 */
final class ChangeoverStudyAnalysis
{
    /** @return array<string, mixed> */
    public function analyse(StudyDataset $data): array
    {
        if ($data->study->method !== 'smed') {
            return ['applicable' => false, 'reason' => 'Changeover analysis applies to the SMED methodology.'];
        }

        $changeovers = [];
        $withoutCycle = 0;
        foreach ($data->rows as $r) {
            if ($r['cycle_no'] === null) {
                $withoutCycle++;

                continue;
            }
            $id = $r['observer_id'].'#'.$r['cycle_no'];
            $changeovers[$id] ??= ['observer_id' => $r['observer_id'], 'cycle_no' => $r['cycle_no'], 'started_at' => $r['started_at'], 'total_ms' => 0, 'elements' => [], 'equipment_id' => $r['equipment_id']];
            $c = &$changeovers[$id];
            $c['total_ms'] += $r['duration_ms'];
            $c['elements'][$r['element']] = ($c['elements'][$r['element']] ?? 0) + $r['duration_ms'];
            $c['started_at'] = min($c['started_at'], $r['started_at']);
            $c['equipment_id'] ??= $r['equipment_id'];
            unset($c);
        }
        uasort($changeovers, fn ($a, $b) => strcmp($a['started_at'], $b['started_at']));
        $count = count($changeovers);
        $plan = (array) $data->setting('smed_elements', []);

        $inputs = [];
        $observed = [];
        foreach ($data->byElement() as $key => $rows) {
            $inCycles = array_filter($rows, fn ($r) => $r['cycle_no'] !== null);
            if (! $inCycles) {
                continue;
            }
            $perChangeover = $count ? array_sum(array_column($inCycles, 'duration_ms')) / 1000 / $count : 0.0;
            $p = (array) ($plan[$key] ?? []);
            $inputs[] = [
                'key' => $key, 'code' => $data->elements[$key]['code'], 'name' => $data->elements[$key]['name'],
                'per_changeover_s' => $perChangeover,
                'type' => $p['type'] ?? null, 'action' => $p['action'] ?? 'keep', 'reduction_pct' => $p['reduction_pct'] ?? null,
            ];
            $stats = DescriptiveStats::of(array_column($inCycles, 'duration_ms'));
            $observed[$key] = [
                'element' => $data->elementRef($key),
                'occurrences' => count($inCycles),
                'in_changeovers' => count(array_filter($changeovers, fn ($c) => isset($c['elements'][$key]))),
                'stats' => StudyAnalysisService::secondsStats($stats),
                'note' => isset($p['note']) ? (string) $p['note'] : null,
            ];
        }

        $calc = Smed::compute($inputs);
        foreach ($calc['elements'] as &$e) {
            $e += $observed[$e['key']];
        }
        unset($e);
        $annual = Smed::annual($calc['internal_reduction_s'], self::num($data->setting('changeovers_per_year')), self::num($data->setting('downtime_cost_per_hour')));

        // Each changeover's machine-stopped time under today's classification.
        $sides = array_column($calc['elements'], 'counted_as', 'key');
        $service = app(StudyAnalysisService::class);
        $run = [];
        $i = 0;
        foreach ($changeovers as $c) {
            $internal = 0;
            foreach ($c['elements'] as $k => $ms) {
                $internal += ($sides[$k] ?? 'internal') === 'internal' ? $ms : 0;
            }
            $run[] = [
                'index' => ++$i, 'observer' => $service->label('observer', $c['observer_id']), 'cycle_no' => $c['cycle_no'],
                'started_at' => \Carbon\CarbonImmutable::parse($c['started_at'])->toIso8601String(), 'equipment' => $c['equipment_id'] ? $service->label('equipment', $c['equipment_id']) : null,
                'total_s' => StudyAnalysisService::s($c['total_ms']), 'internal_s' => StudyAnalysisService::s($internal),
                'elements_timed' => count($c['elements']),
            ];
        }
        $totals = DescriptiveStats::of(array_column($changeovers, 'total_ms'));

        $notes = [];
        if ($count === 0) {
            $notes[] = 'No changeover recorded yet: time each changeover as one cycle.';
        }
        if ($calc['unclassified']) {
            $notes[] = count($calc['unclassified']).' element(s) not yet classified internal or external; they are counted as internal (machine stopped) until classified.';
        }
        if ($withoutCycle) {
            $notes[] = "{$withoutCycle} observation(s) have no cycle number and are left out: each changeover must be one cycle.";
        }

        return [
            'applicable' => true,
            'changeovers' => $count,
            'changeover_stats' => StudyAnalysisService::secondsStats($totals),
            'current' => $calc['current'],
            'proposed' => $calc['proposed'],
            'internal_reduction_s' => $calc['internal_reduction_s'],
            'internal_reduction_share' => $calc['internal_reduction_share'],
            'by_action' => $calc['by_action'],
            'annual' => $annual,
            'elements' => $calc['elements'],
            'unclassified' => $calc['unclassified'],
            'run' => $run,
            'settings' => ['changeovers_per_year' => $annual['changeovers_per_year'], 'downtime_cost_per_hour' => self::num($data->setting('downtime_cost_per_hour'))],
            'notes' => $notes,
        ];
    }

    private static function num(mixed $v): ?float
    {
        return $v !== null && $v !== '' ? (float) $v : null;
    }
}
