<?php

namespace App\Modules\Kpi\Services;

use App\Modules\Analysis\Services\StudyAnalysisService;
use App\Modules\Analysis\Services\StudyDataset;
use App\Modules\Configuration\Models\ClassificationScheme;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The whitelisted formula variables, computed from the valid observations of one or more
 * studies (pooled for project KPIs). Times in seconds, shares as fractions 0..1. A variable
 * that the data cannot support is null, so the KPI shows "No data" instead of a made-up 0.
 */
final class KpiInputs
{
    /**
     * @param  list<StudyDataset>  $datasets
     * @param  array<string, mixed>  $filters  element_codes, value_class (va|bva|nva), semantics
     * @return array<string, float|int|list<float>|null>
     */
    public static function compute(array $datasets, array $filters = []): array
    {
        $rows = [];
        $standard = 0;
        $standardKnown = false;
        $batchIds = [];
        foreach ($datasets as $d) {
            foreach (self::filter($d, $filters) as $r) {
                $r['cycle_key'] = $r['cycle_no'] !== null ? $d->study->id.'#'.$r['observer_id'].'#'.$r['cycle_no'] : null;
                $rows[] = $r;
                if ($r['batch_id']) {
                    $batchIds[$r['batch_id']] = true;
                }
            }
            foreach ($d->elements as $key => $e) {
                if ($e['standard_time_ms'] !== null && $e['order'] < 10_000 && self::elementAllowed($e['code'], $filters)) {
                    $standard += $e['standard_time_ms'];
                    $standardKnown = true;
                }
            }
        }

        $n = count($rows);
        $sum = fn (callable $pick) => array_sum(array_map(fn ($r) => $pick($r) ? $r['duration_ms'] : 0, $rows)) / 1000;
        $sem = fn (array $s) => fn ($r) => StudyDataset::hasSemantic($r, $s) !== null;
        $bucket = fn (string $semantic) => fn ($r) => ($c = StudyDataset::hasSemantic($r, array_keys(StudyAnalysisService::VALUE_SEMANTICS))) && $c['semantic'] === $semantic;

        // Complete cycles: a cycle that covers every element observed in its study.
        $cycles = [];
        $elementsPerStudy = [];
        foreach ($rows as $r) {
            $elementsPerStudy[strstr((string) $r['cycle_key'], '#', true) ?: '-'][$r['element']] = true;
        }
        foreach ($rows as $r) {
            if ($r['cycle_key'] === null) {
                continue;
            }
            $cycles[$r['cycle_key']]['total'] = ($cycles[$r['cycle_key']]['total'] ?? 0) + $r['duration_ms'];
            $cycles[$r['cycle_key']]['touch'] = ($cycles[$r['cycle_key']]['touch'] ?? 0) + (($c = StudyDataset::hasSemantic($r, ['value_added', 'business_value_added'])) ? $r['duration_ms'] : 0);
            $cycles[$r['cycle_key']]['elements'][$r['element']] = true;
        }
        $complete = array_filter($cycles, fn ($c, $k) => count($c['elements']) === count($elementsPerStudy[strstr($k, '#', true)] ?? []), ARRAY_FILTER_USE_BOTH);
        $cycleTimes = array_values(array_map(fn ($c) => $c['total'] / 1000, $complete));
        $touch = array_values(array_map(fn ($c) => $c['touch'] / 1000, $complete));

        $starts = array_column($rows, 'started_at');
        $processDuration = null;
        if ($rows) {
            $first = CarbonImmutable::parse(min($starts));
            $last = max(array_map(fn ($r) => CarbonImmutable::parse($r['started_at'])->getTimestampMs() + $r['duration_ms'], $rows));
            $processDuration = max(0, ($last - $first->getTimestampMs()) / 1000);
        }

        $batchDuration = null;
        if ($batchIds) {
            $durations = DB::table('batches')->whereIn('id', array_keys($batchIds))->whereNotNull('started_at')->whereNotNull('ended_at')
                ->selectRaw('extract(epoch from (ended_at - started_at)) as s')->pluck('s')->map(fn ($s) => (float) $s)->all();
            $batchDuration = $durations ? array_sum($durations) / count($durations) : null;
        }

        // Work sampling: a sample is an observation carrying a sampling category.
        $samples = array_values(array_filter($rows, fn ($r) => isset($r['classes'][ClassificationScheme::SAMPLING_CATEGORY])));
        $working = count(array_filter($samples, fn ($r) => in_array($r['classes'][ClassificationScheme::SAMPLING_CATEGORY]['semantic'], ['work', 'value_added', 'business_value_added'], true)));
        $quantities = array_filter(array_column($rows, 'quantity'), fn ($q) => $q !== null);

        // Work sampling shares by meaning; process-study figures per case.
        $groups = ['productive' => 0, 'support' => 0, 'waiting' => 0, 'idle' => 0, 'other' => 0];
        foreach ($samples as $r) {
            $groups[\App\Modules\Analysis\Services\StudyAnalysisService::samplingGroup($r['classes'][ClassificationScheme::SAMPLING_CATEGORY]['semantic'])]++;
        }
        $share = fn (string $g) => $samples ? $groups[$g] / count($samples) : null;
        $cases = [];
        foreach ($datasets as $d) {
            if ($d->study->method === 'process') {
                array_push($cases, ...(app(\App\Modules\Analysis\Services\ProcessStudyAnalysis::class)->analyse($d)['case_list'] ?? []));
            }
        }
        $caseMean = fn (string $k) => $cases ? array_sum(array_column($cases, $k)) / count($cases) : null;

        // SMED and line balancing: one result per study, averaged when several are pooled.
        $smed = [];
        $lines = [];
        $oees = [];
        foreach ($datasets as $d) {
            if ($d->study->method === 'smed' && ($r = app(\App\Modules\Analysis\Services\ChangeoverStudyAnalysis::class)->analyse($d))['changeovers'] > 0) {
                $smed[] = $r;
            }
            if ($d->study->method === 'oee') {
                $oees[] = app(\App\Modules\Analysis\Services\OeeStudyAnalysis::class)->analyse($d);
            }
            if ($d->study->method === 'line_balancing') {
                $lines[] = app(\App\Modules\Analysis\Services\LineBalanceStudyAnalysis::class)->analyse($d);
            }
        }
        $avg = function (array $results, callable $pick) {
            $vals = array_values(array_filter(array_map($pick, $results), fn ($v) => $v !== null));

            return $vals ? array_sum($vals) / count($vals) : null;
        };
        $distance = array_sum(array_map(fn ($r) => $r['distance_m'] ?? 0, $rows));
        $sortedCycles = $cycleTimes;
        sort($sortedCycles);

        return [
            'median_cycle_time' => $sortedCycles ? \App\Modules\Analysis\Calculations\DescriptiveStats::percentileSorted($sortedCycles, 50) : null,
            'productive_share' => $share('productive'),
            'support_share' => $share('support'),
            'idle_share' => $share('idle'),
            'sampled_waiting_share' => $share('waiting'),
            'utilisation' => $samples ? ($groups['productive'] + $groups['support']) / count($samples) : null,
            'distance' => $distance > 0 ? $distance : null,
            'distance_per_cycle' => $distance > 0 && $cycles ? $distance / count($cycles) : null,
            'case_count' => count($cases),
            'lead_time' => $caseMean('lead_time_s'),
            'processing_time' => $caseMean('processing_time_s'),
            'process_waiting_time' => $caseMean('waiting_time_s'),
            'handoff_count' => $caseMean('handoffs'),
            'rework_count' => $caseMean('rework'),
            'process_efficiency' => $cases && array_sum(array_column($cases, 'lead_time_s')) > 0 ? array_sum(array_column($cases, 'processing_time_s')) / array_sum(array_column($cases, 'lead_time_s')) : null,
            'lead_times' => array_column($cases, 'lead_time_s'),
            'changeover_count' => $smed ? array_sum(array_column($smed, 'changeovers')) : null,
            'changeover_time' => $avg($smed, fn ($r) => $r['changeover_stats']['mean_s']),
            'internal_setup_time' => $avg($smed, fn ($r) => $r['current']['internal_s']),
            'external_setup_time' => $avg($smed, fn ($r) => $r['current']['external_s']),
            'proposed_internal_setup_time' => $avg($smed, fn ($r) => $r['proposed']['internal_s']),
            'internal_reduction_share' => $avg($smed, fn ($r) => $r['internal_reduction_share']),
            'takt_time' => $avg($lines, fn ($r) => $r['takt_s']),
            'line_cycle_time' => $avg($lines, fn ($r) => $r['current']['cycle_time_s']),
            'balance_efficiency' => $avg($lines, fn ($r) => $r['current']['efficiency']),
            'station_count' => $avg($lines, fn ($r) => $r['current']['stations'] ?: null),
            'min_station_count' => $avg($lines, fn ($r) => $r['min_stations']),
            'line_capacity_per_hour' => $avg($lines, fn ($r) => $r['current']['capacity_per_hour']),
            'availability' => $avg($oees, fn ($r) => $r['availability']),
            'performance' => $avg($oees, fn ($r) => $r['performance']),
            'quality_rate' => $avg($oees, fn ($r) => $r['quality']),
            'oee' => $avg($oees, fn ($r) => $r['oee']),
            'teep' => $avg($oees, fn ($r) => $r['teep']),
            'planned_production_time' => $oees ? array_sum(array_column($oees, 'planned_production_s')) : null,
            'downtime' => $oees ? array_sum(array_map(fn ($r) => $r['state_seconds']['breakdown'] + $r['state_seconds']['setup'], $oees)) : null,
            'good_units' => $oees ? array_sum(array_map(fn ($r) => $r['units']['good'], $oees)) : null,
            'reject_units' => $oees ? array_sum(array_map(fn ($r) => $r['units']['reject'], $oees)) : null,
            'mttr' => $avg($oees, fn ($r) => $r['reliability']['mttr_s']),
            'mtbf' => $avg($oees, fn ($r) => $r['reliability']['mtbf_s']),
            'observation_count' => $n,
            'observed_time' => $n ? $sum(fn () => true) : null,
            'cycle_time' => $cycleTimes ? array_sum($cycleTimes) / count($cycleTimes) : null,
            'cycle_count' => count($cycleTimes),
            'touch_time' => $touch ? array_sum($touch) / count($touch) : null,
            'va_time' => $n ? $sum($bucket('value_added')) : null,
            'bva_time' => $n ? $sum($bucket('business_value_added')) : null,
            'nva_time' => $n ? $sum($bucket('non_value_added')) : null,
            'wait_time' => $n ? $sum($sem(['waiting', 'delay'])) : null,
            'walk_time' => $n ? $sum($sem(['walking', 'transport'])) : null,
            'search_time' => $n ? $sum($sem(['searching'])) : null,
            'idle_time' => $n ? $sum($sem(['idle'])) : null,
            'delay_time' => $n ? $sum(fn ($r) => isset($r['classes'][ClassificationScheme::DELAY_REASON])) : null,
            'quantity' => $quantities ? array_sum($quantities) : null,
            'batch_duration' => $batchDuration,
            'process_duration' => $processDuration,
            'standard_time' => $standardKnown ? $standard / 1000 : null,
            'operator_count' => count(array_unique(array_filter(array_column($rows, 'operator_id')))),
            'equipment_count' => count(array_unique(array_filter(array_column($rows, 'equipment_id')))),
            'sample_count' => count($samples),
            'working_share' => $samples ? $working / count($samples) : null,
            'durations' => array_map(fn ($r) => $r['duration_ms'] / 1000, $rows),
            'cycle_times' => $cycleTimes,
        ];
    }

    /** @return list<array<string, mixed>> */
    private static function filter(StudyDataset $d, array $filters): array
    {
        $rows = $d->rows;
        if (! empty($filters['element_codes'])) {
            $rows = array_filter($rows, fn ($r) => self::elementAllowed($d->elements[$r['element']]['code'] ?? null, $filters));
        }
        if (! empty($filters['value_class'])) {
            $wanted = array_flip((array) $filters['value_class']);
            $rows = array_filter($rows, function ($r) use ($wanted) {
                $c = StudyDataset::hasSemantic($r, array_keys(StudyAnalysisService::VALUE_SEMANTICS));

                return $c && isset($wanted[StudyAnalysisService::VALUE_SEMANTICS[$c['semantic']]]);
            });
        }
        if (! empty($filters['semantics'])) {
            $rows = array_filter($rows, fn ($r) => StudyDataset::hasSemantic($r, (array) $filters['semantics']) !== null);
        }

        return array_values($rows);
    }

    private static function elementAllowed(?string $code, array $filters): bool
    {
        if (empty($filters['element_codes'])) {
            return true;
        }

        return $code !== null && in_array(mb_strtolower($code), array_map('mb_strtolower', (array) $filters['element_codes']), true);
    }
}
