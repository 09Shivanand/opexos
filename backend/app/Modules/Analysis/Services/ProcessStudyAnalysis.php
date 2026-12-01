<?php

namespace App\Modules\Analysis\Services;

use App\Modules\Analysis\Calculations\DescriptiveStats;
use App\Modules\Process\Models\ProcessMapStep;
use Carbon\CarbonImmutable;

/**
 * Process Study analysis. Observations are timed steps of the study's process map; a *case*
 * is one item travelling through it (case reference, else batch, else observer cycle).
 *
 * Per case:
 *   lead time       first step start → last step end
 *   processing time time on activity, decision, approval, handoff, rework and loop steps
 *   waiting time    time on wait steps + untracked gaps between consecutive steps
 *   handoffs        changes of swimlane between consecutive steps (handoff steps when no lanes)
 *   rework          observations on rework steps + repeated visits to a (non-decision) step
 *   efficiency      processing ÷ lead time
 */
final class ProcessStudyAnalysis
{
    /** @return array<string, mixed> */
    public function analyse(StudyDataset $data): array
    {
        if ($data->study->method !== 'process') {
            return ['applicable' => false, 'reason' => 'Process analysis applies to Process Study methodology.'];
        }
        $cases = [];
        foreach ($data->rows as $r) {
            if (! str_starts_with($r['element'], 'step:')) {
                continue;
            }
            $key = $r['case_ref'] ?? ($r['batch_id'] ? 'batch:'.$r['batch_id'] : ($r['cycle_no'] !== null ? $r['observer_id'].'#'.$r['cycle_no'] : $r['id']));
            $cases[$key][] = $r;
        }

        $perCase = [];
        $stepTotals = [];
        $laneTotals = [];
        foreach ($cases as $key => $rows) {
            usort($rows, fn ($a, $b) => strcmp($a['started_at'], $b['started_at']));
            $start = CarbonImmutable::parse($rows[0]['started_at'])->getTimestampMs();
            $end = max(array_map(fn ($r) => CarbonImmutable::parse($r['started_at'])->getTimestampMs() + $r['duration_ms'], $rows));
            $lead = max(0, $end - $start);
            $processing = 0;
            $waitSteps = 0;
            $handoffs = 0;
            $handoffSteps = 0;
            $rework = 0;
            $seen = [];
            $prevLane = null;
            $prevEnd = null;
            $gaps = 0;
            foreach ($rows as $r) {
                $el = $data->elements[$r['element']] ?? [];
                $type = $el['step_type'] ?? 'activity';
                $lane = $el['lane'] ?? null;
                $t0 = CarbonImmutable::parse($r['started_at'])->getTimestampMs();
                if ($prevEnd !== null && $t0 > $prevEnd) {
                    $gaps += $t0 - $prevEnd;
                }
                $prevEnd = max($prevEnd ?? 0, $t0 + $r['duration_ms']);
                if (in_array($type, ProcessMapStep::WAITING, true)) {
                    $waitSteps += $r['duration_ms'];
                } else {
                    $processing += $r['duration_ms'];
                }
                if ($type === 'handoff') {
                    $handoffSteps++;
                }
                if ($lane !== null && $prevLane !== null && $lane !== $prevLane) {
                    $handoffs++;
                }
                $prevLane = $lane ?? $prevLane;
                // A rework step, or doing the same work step again; re-passing a decision is part of the loop, not extra rework.
                if ($type === 'rework' || (isset($seen[$r['element']]) && $type !== 'decision')) {
                    $rework++;
                }
                $seen[$r['element']] = true;
                $stepTotals[$r['element']][] = $r['duration_ms'];
                if ($lane !== null) {
                    $laneTotals[$lane] = ($laneTotals[$lane] ?? 0) + $r['duration_ms'];
                }
            }
            $anyLanes = count(array_filter(array_map(fn ($r) => $data->elements[$r['element']]['lane'] ?? null, $rows))) > 0;
            $perCase[] = [
                'case' => $rows[0]['case_ref'] ?? $key,
                'steps' => count($rows),
                'started_at' => CarbonImmutable::createFromTimestampMs($start)->toIso8601String(),
                'lead_time_s' => round($lead / 1000, 3),
                'processing_time_s' => round($processing / 1000, 3),
                'waiting_time_s' => round(($waitSteps + $gaps) / 1000, 3),
                'wait_step_s' => round($waitSteps / 1000, 3),
                'untracked_gap_s' => round($gaps / 1000, 3),
                'handoffs' => $anyLanes ? $handoffs : $handoffSteps,
                'rework' => $rework,
                'efficiency' => $lead > 0 ? round($processing / $lead, 4) : null,
                'observation_ids' => array_column($rows, 'id'),
            ];
        }

        $stat = fn (string $k) => DescriptiveStats::of(array_column($perCase, $k));
        $fmt = fn (array $s) => ['n' => $s['n'], 'mean' => $s['mean'] !== null ? round($s['mean'], 3) : null, 'median' => $s['median'] !== null ? round($s['median'], 3) : null, 'min' => $s['min'], 'max' => $s['max'], 'cv' => $s['cv'] !== null ? round($s['cv'], 4) : null];
        $leadMean = $stat('lead_time_s')['mean'];

        $steps = [];
        foreach ($stepTotals as $key => $durations) {
            $s = DescriptiveStats::of($durations);
            $steps[] = ['element' => $data->elementRef($key), 'n' => $s['n'], 'mean_s' => round($s['mean'] / 1000, 3), 'median_s' => round($s['median'] / 1000, 3),
                'total_s' => round($s['sum'] / 1000, 3), 'cv' => $s['cv'] !== null ? round($s['cv'], 4) : null,
                'share_of_lead_time' => $leadMean ? round(($s['sum'] / 1000 / max(1, count($perCase))) / $leadMean, 4) : null];
        }
        usort($steps, fn ($a, $b) => $b['total_s'] <=> $a['total_s']);
        $lanes = [];
        $laneSum = array_sum($laneTotals) ?: 1;
        foreach ($laneTotals as $lane => $ms) {
            $lanes[] = ['lane' => $lane, 'time_s' => round($ms / 1000, 3), 'share' => round($ms / $laneSum, 4)];
        }
        usort($lanes, fn ($a, $b) => $b['time_s'] <=> $a['time_s']);

        $totals = fn (string $k) => array_sum(array_column($perCase, $k));

        return [
            'applicable' => true,
            'cases' => count($perCase),
            'lead_time_s' => $fmt($stat('lead_time_s')),
            'processing_time_s' => $fmt($stat('processing_time_s')),
            'waiting_time_s' => $fmt($stat('waiting_time_s')),
            'handoffs' => $fmt($stat('handoffs')),
            'rework' => $fmt($stat('rework')),
            'efficiency' => $totals('lead_time_s') > 0 ? round($totals('processing_time_s') / $totals('lead_time_s'), 4) : null,
            'breakdown' => [
                'processing_s' => round($totals('processing_time_s'), 3),
                'wait_steps_s' => round($totals('wait_step_s'), 3),
                'untracked_gaps_s' => round($totals('untracked_gap_s'), 3),
            ],
            'steps' => $steps,
            'lanes' => $lanes,
            'case_list' => array_slice($perCase, 0, 500),
        ];
    }
}
