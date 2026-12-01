<?php

namespace App\Modules\Analysis\Services;

use App\Modules\Analysis\Calculations\ControlChart;
use App\Modules\Analysis\Calculations\DescriptiveStats;
use App\Modules\Analysis\Calculations\OutlierDetector;
use App\Modules\Analysis\Calculations\ProportionStats;
use App\Modules\Analysis\Calculations\SampleSize;
use App\Modules\Analysis\Calculations\StandardTime;
use App\Modules\Analysis\Calculations\WelchTest;
use App\Modules\Configuration\Models\ClassificationScheme;
use App\Modules\Engagement\Models\Study;
use Illuminate\Support\Facades\DB;

/**
 * Study analysis from valid observations only. Every block returns the numbers, the inputs it
 * used and the filter that lists the underlying observations, so each figure can be traced.
 * Times are reported in seconds (3 decimals); raw data is stored in milliseconds.
 */
final class StudyAnalysisService
{
    public const KINDS = ['time', 'cycle', 'motion', 'value', 'delays', 'comparison', 'sampling', 'sample-size', 'summary', 'bottleneck', 'process', 'smed', 'line-balance', 'oee'];

    public const DIMENSIONS = ['operator' => 'operator_id', 'shift' => 'shift_id', 'batch' => 'batch_id', 'observer' => 'observer_id', 'equipment' => 'equipment_id', 'team' => 'team_id', 'location' => 'location_id'];

    public const VALUE_SEMANTICS = ['value_added' => 'va', 'business_value_added' => 'bva', 'non_value_added' => 'nva'];

    /** Work-sampling groups, by category semantics. */
    public const SAMPLING_GROUPS = [
        'productive' => ['work', 'value_added', 'business_value_added', 'handling'],
        'support' => ['documentation', 'communication', 'inspection', 'setup', 'cleaning', 'walking', 'transport'],
        'waiting' => ['waiting', 'delay'],
        'idle' => ['idle'],
        'other' => [],
    ];

    public static function samplingGroup(?string $semantic): string
    {
        foreach (self::SAMPLING_GROUPS as $g => $semantics) {
            if ($semantic !== null && in_array($semantic, $semantics, true)) {
                return $g;
            }
        }

        return 'other';
    }

    public const WASTE_MOTIONS = ['waiting', 'walking', 'searching', 'transport', 'idle', 'delay'];

    /** @var array<string, array<string, string>> */
    private array $labels = [];

    private ?string $labelsTenant = null;

    /**
     * @param  array<string, mixed>  $options  group_by, dimension, include_outliers
     * @return array<string, mixed>
     */
    public function analyse(StudyDataset $data, string $kind, array $options = []): array
    {
        $result = match ($kind) {
            'time' => $this->time($data, $options),
            'cycle' => $this->cycle($data, $options),
            'motion' => $this->motion($data),
            'value' => $this->value($data),
            'delays' => $this->delays($data),
            'comparison' => $this->comparison($data, $options),
            'sampling' => $this->sampling($data),
            'sample-size' => $this->sampleSize($data),
            'summary' => $this->summary($data),
            'bottleneck' => $this->bottleneck($data),
            'process' => app(ProcessStudyAnalysis::class)->analyse($data),
            'smed' => app(ChangeoverStudyAnalysis::class)->analyse($data),
            'line-balance' => app(LineBalanceStudyAnalysis::class)->analyse($data),
            'oee' => app(OeeStudyAnalysis::class)->analyse($data),
        };

        return ['kind' => $kind, 'study_id' => $data->study->id, 'method' => $data->study->method, 'observation_count' => count($data->rows), 'input_hash' => $data->inputHash, 'filters' => (object) $data->filters] + $result;
    }

    // ---- Time ------------------------------------------------------------------------------

    /** @return array<string, mixed> */
    public function time(StudyDataset $data, array $options = []): array
    {
        $k = (float) $data->setting('outlier_k', 1.5);
        $includeOutliers = (bool) ($options['include_outliers'] ?? true);
        $ratingMethod = (string) $data->setting('rating_method', $data->setting('rating_enabled', false) ? 'per_observation' : 'none');
        $ratingEnabled = $ratingMethod !== 'none';
        $studyRating = (int) $data->setting('study_rating', 100);
        $allowanceMethod = (string) $data->setting('allowance_method', 'percent');
        $allowance = (float) ($allowanceMethod === 'fixed_seconds' ? $data->setting('allowance_seconds', 0) : $data->setting('allowance_percent', 0));
        $overrides = (array) $data->setting('element_allowances', []);
        $accuracy = (float) $data->setting('accuracy_target', 0.05);
        $confidence = (float) $data->setting('confidence', 0.95);

        $elements = [];
        foreach ($data->byElement() as $key => $rows) {
            $durations = [];
            foreach ($rows as $r) {
                $durations[$r['id']] = $r['duration_ms'];
            }
            $outliers = OutlierDetector::tukey($durations, $k);
            $used = $includeOutliers ? $rows : array_values(array_filter($rows, fn ($r) => ! isset($outliers['outliers'][$r['id']])));
            $stats = DescriptiveStats::of(array_column($used, 'duration_ms'));
            $nodeId = $data->elements[$key]['process_node_id'];
            $elementAllowance = $nodeId !== null && isset($overrides[$nodeId]) ? (float) $overrides[$nodeId] : $allowance;
            $std = StandardTime::computeWith(array_map(fn ($r) => ['duration_ms' => $r['duration_ms'], 'rating' => $r['rating']], $used), $ratingMethod, $studyRating, $allowanceMethod, $elementAllowance);
            $size = SampleSize::forMean($stats['n'], $stats['mean'], $stats['sd'], $accuracy, $confidence);

            $elements[] = [
                'element' => $data->elementRef($key),
                'stats' => self::secondsStats($stats),
                'box' => self::box($durations, $outliers),
                'outliers' => array_map(fn ($id, $side) => ['observation_id' => $id, 'side' => $side, 'duration_s' => self::s($durations[$id])], array_keys($outliers['outliers']), $outliers['outliers']),
                'outlier_fences_s' => ['lower' => self::s($outliers['lower_fence']), 'upper' => self::s($outliers['upper_fence']), 'k' => $k],
                'suspect_count' => count(array_filter($rows, fn ($r) => $r['suspect'])),
                'standard_time' => self::secondsStandard($std),
                'current_standard_time_s' => self::s($data->elements[$key]['standard_time_ms']),
                'sample_size' => $size + ['message' => self::sampleMessage($size, $accuracy, $confidence)],
                'groups' => isset($options['group_by'], self::DIMENSIONS[$options['group_by']]) ? $this->groupStats($data, $used, (string) $options['group_by']) : null,
                'trace' => ['element' => $key, 'observation_count' => count($rows)],
            ];
        }

        return [
            'settings' => ['rating_enabled' => $ratingEnabled, 'rating_method' => $ratingMethod, 'study_rating' => $studyRating, 'allowance_method' => $allowanceMethod, 'allowance_percent' => $allowanceMethod === 'percent' ? $allowance : null, 'allowance_seconds' => $allowanceMethod === 'fixed_seconds' ? $allowance : null, 'element_allowances' => (object) $overrides, 'accuracy_target' => $accuracy, 'confidence' => $confidence, 'outlier_k' => $k, 'include_outliers' => $includeOutliers],
            'elements' => $elements,
        ];
    }

    /** @return list<array<string, mixed>> */
    private function groupStats(StudyDataset $data, array $rows, string $dimension): array
    {
        $col = self::DIMENSIONS[$dimension];
        $groups = [];
        foreach ($rows as $r) {
            $groups[$r[$col] ?? 'none'][] = $r['duration_ms'];
        }
        $out = [];
        foreach ($groups as $id => $values) {
            $out[] = ['id' => $id === 'none' ? null : $id, 'label' => $this->label($dimension, $id === 'none' ? null : $id), 'stats' => self::secondsStats(DescriptiveStats::of($values))];
        }
        usort($out, fn ($a, $b) => strcmp($a['label'], $b['label']));

        return $out;
    }

    // ---- Cycle -----------------------------------------------------------------------------

    /**
     * A cycle is one pass through the observed elements by one observer: rows that share
     * observer and cycle number. Only cycles that cover every observed element count as complete.
     *
     * @return array<string, mixed>
     */
    public function cycle(StudyDataset $data, array $options = []): array
    {
        if ($data->study->method === 'work_sampling') {
            return ['applicable' => false, 'reason' => 'Work-sampling studies record states at moments in time, not cycles.'];
        }

        $elementKeys = array_keys($data->byElement());
        $cycles = [];
        foreach ($data->rows as $r) {
            if ($r['cycle_no'] === null) {
                continue;
            }
            $id = $r['observer_id'].'#'.$r['cycle_no'];
            $cycles[$id] ??= ['observer_id' => $r['observer_id'], 'cycle_no' => $r['cycle_no'], 'started_at' => $r['started_at'], 'total_ms' => 0, 'elements' => [], 'observation_ids' => [], 'suspect' => false, 'batch_id' => $r['batch_id'], 'operator_id' => $r['operator_id'], 'shift_id' => $r['shift_id']];
            $c = &$cycles[$id];
            $c['total_ms'] += $r['duration_ms'];
            $c['elements'][$r['element']] = ($c['elements'][$r['element']] ?? 0) + $r['duration_ms'];
            $c['observation_ids'][] = $r['id'];
            $c['suspect'] = $c['suspect'] || $r['suspect'];
            if ($r['started_at'] < $c['started_at']) {
                $c['started_at'] = $r['started_at'];
            }
            unset($c);
        }

        $complete = array_filter($cycles, fn ($c) => count($c['elements']) === count($elementKeys));
        usort($complete, fn ($a, $b) => strcmp($a['started_at'], $b['started_at']) ?: $a['cycle_no'] <=> $b['cycle_no']);

        $totals = array_column($complete, 'total_ms');
        $stats = DescriptiveStats::of($totals);
        $control = ControlChart::individuals($totals);
        $keyed = [];
        foreach ($complete as $i => $c) {
            $keyed[(string) $i] = $c['total_ms'];
        }
        $outliers = OutlierDetector::tukey($keyed, (float) $data->setting('outlier_k', 1.5))['outliers'];

        // Element contribution (Pareto) on complete cycles.
        $contribution = [];
        foreach ($elementKeys as $key) {
            $vals = array_map(fn ($c) => $c['elements'][$key] ?? 0, $complete);
            $mean = $vals ? array_sum($vals) / count($vals) : 0;
            $contribution[] = ['element' => $data->elementRef($key), 'mean_s' => self::s($mean), 'share' => $stats['mean'] ? round($mean / $stats['mean'], 4) : null];
        }
        usort($contribution, fn ($a, $b) => $b['mean_s'] <=> $a['mean_s']);
        $cum = 0.0;
        foreach ($contribution as &$row) {
            $cum += $row['share'] ?? 0;
            $row['cumulative_share'] = round($cum, 4);
        }
        unset($row);

        return [
            'applicable' => true,
            'element_count' => count($elementKeys),
            'cycles_total' => count($cycles),
            'cycles_complete' => count($complete),
            'stats' => self::secondsStats($stats),
            'control' => ['mean_s' => self::s($control['mean']), 'ucl_s' => self::s($control['ucl']), 'lcl_s' => self::s($control['lcl']), 'mr_bar_s' => self::s($control['mr_bar'])],
            'run' => array_map(fn ($i, $c) => [
                'index' => $i + 1,
                'observer' => $this->label('observer', $c['observer_id']),
                'cycle_no' => $c['cycle_no'],
                'started_at' => self::iso($c['started_at']),
                'total_s' => self::s($c['total_ms']),
                'batch' => $c['batch_id'] ? $this->label('batch', $c['batch_id']) : null,
                'outlier' => $outliers[(string) $i] ?? null,
                'out_of_control' => in_array($i, $control['out_of_control'], true),
                'suspect' => $c['suspect'],
                'observation_ids' => $c['observation_ids'],
            ], array_keys($complete), array_values($complete)),
            'contribution' => $contribution,
        ];
    }

    // ---- Motion ----------------------------------------------------------------------------

    /** @return array<string, mixed> */
    public function motion(StudyDataset $data): array
    {
        $byValue = [];
        $total = 0;
        $distance = 0.0;
        $cycleKeys = [];
        $perElement = [];
        $perOperator = [];
        foreach ($data->rows as $r) {
            $total += $r['duration_ms'];
            $c = StudyDataset::classOf($r, ClassificationScheme::MOTION);
            $vk = $c['value_id'] ?? 'unclassified';
            $byValue[$vk] ??= ['value_id' => $c['value_id'] ?? null, 'code' => $c['code'] ?? null, 'label' => $c['label'] ?? 'Not classified', 'semantic' => $c['semantic'] ?? null, 'time_ms' => 0, 'count' => 0, 'distance_m' => 0.0];
            $byValue[$vk]['time_ms'] += $r['duration_ms'];
            $byValue[$vk]['count']++;
            $byValue[$vk]['distance_m'] += $r['distance_m'] ?? 0;
            $distance += $r['distance_m'] ?? 0;
            if ($r['cycle_no'] !== null) {
                $cycleKeys[$r['observer_id'].'#'.$r['cycle_no']] = true;
            }
            $perElement[$r['element']][$vk] = ($perElement[$r['element']][$vk] ?? 0) + $r['duration_ms'];
            if ($r['operator_id']) {
                $perOperator[$r['operator_id']][$vk] = ($perOperator[$r['operator_id']][$vk] ?? 0) + $r['duration_ms'];
            }
        }
        uasort($byValue, fn ($a, $b) => $b['time_ms'] <=> $a['time_ms']);

        $categories = [];
        $cum = 0;
        foreach ($byValue as $v) {
            $share = $total ? $v['time_ms'] / $total : 0;
            $cum += $share;
            $categories[] = [
                'value_id' => $v['value_id'], 'code' => $v['code'], 'label' => $v['label'], 'semantic' => $v['semantic'],
                'waste' => in_array($v['semantic'], self::WASTE_MOTIONS, true),
                'time_s' => self::s($v['time_ms']), 'count' => $v['count'], 'share' => round($share, 4), 'cumulative_share' => round($cum, 4),
                'distance_m' => round($v['distance_m'], 2),
            ];
        }
        $shareOf = fn (array $sem) => $total ? round(array_sum(array_map(fn ($v) => in_array($v['semantic'], $sem, true) ? $v['time_ms'] : 0, $byValue)) / $total, 4) : null;

        $breakdown = function (array $map, callable $ref) use ($byValue) {
            $out = [];
            foreach ($map as $id => $vals) {
                $sum = array_sum($vals);
                $out[] = ['ref' => $ref($id), 'total_s' => self::s($sum), 'by_category' => array_map(fn ($vk, $ms) => ['value_id' => $byValue[$vk]['value_id'], 'label' => $byValue[$vk]['label'], 'time_s' => self::s($ms), 'share' => $sum ? round($ms / $sum, 4) : 0], array_keys($vals), $vals)];
            }

            return $out;
        };

        return [
            'total_s' => self::s($total),
            'distance_m' => round($distance, 2),
            'distance_per_cycle_m' => $cycleKeys && $distance > 0 ? round($distance / count($cycleKeys), 2) : null,
            'classified_share' => $total ? round(1 - (($byValue['unclassified']['time_ms'] ?? 0) / $total), 4) : null,
            'waiting_share' => $shareOf(['waiting', 'delay']),
            'idle_share' => $shareOf(['idle']),
            'walking_share' => $shareOf(['walking', 'transport']),
            'searching_share' => $shareOf(['searching']),
            'categories' => $categories,
            'by_element' => $breakdown($perElement, fn ($k) => $data->elementRef($k)),
            'by_operator' => $breakdown($perOperator, fn ($id) => ['id' => $id, 'label' => $this->label('operator', $id)]),
        ];
    }

    // ---- Value -----------------------------------------------------------------------------

    /**
     * VA / BVA / NVA from the semantics of the observation's classifications (any scheme),
     * so renaming "Value added" to "Wertschöpfend" changes nothing here.
     *
     * @return array<string, mixed>
     */
    public function value(StudyDataset $data): array
    {
        $buckets = ['va' => 0, 'bva' => 0, 'nva' => 0, 'unclassified' => 0];
        $counts = ['va' => 0, 'bva' => 0, 'nva' => 0, 'unclassified' => 0];
        $perElement = [];
        foreach ($data->rows as $r) {
            $c = StudyDataset::hasSemantic($r, array_keys(self::VALUE_SEMANTICS));
            $b = $c ? self::VALUE_SEMANTICS[$c['semantic']] : 'unclassified';
            $buckets[$b] += $r['duration_ms'];
            $counts[$b]++;
            $perElement[$r['element']] ??= ['va' => 0, 'bva' => 0, 'nva' => 0, 'unclassified' => 0];
            $perElement[$r['element']][$b] += $r['duration_ms'];
        }
        $total = array_sum($buckets);
        $fmt = fn (array $b) => array_map(fn ($ms) => ['time_s' => self::s($ms), 'share' => ($t = array_sum($b)) ? round($ms / $t, 4) : null], $b);

        $elements = [];
        foreach ($data->byElement() as $key => $_) {
            $elements[] = ['element' => $data->elementRef($key)] + $fmt($perElement[$key]);
        }

        return [
            'total_s' => self::s($total),
            'split' => $fmt($buckets),
            'counts' => $counts,
            'by_element' => $elements,
        ];
    }

    // ---- Delays ----------------------------------------------------------------------------

    /** @return array<string, mixed> */
    public function delays(StudyDataset $data): array
    {
        $cycles = [];
        $reasons = [];
        $total = 0;
        foreach ($data->rows as $r) {
            $total += $r['duration_ms'];
            if ($r['cycle_no'] !== null) {
                $cycles[$r['observer_id'].'#'.$r['cycle_no']] = true;
            }
            $c = StudyDataset::classOf($r, ClassificationScheme::DELAY_REASON);
            if (! $c) {
                continue;
            }
            $reasons[$c['value_id']] ??= ['value_id' => $c['value_id'], 'code' => $c['code'], 'label' => $c['label'], 'semantic' => $c['semantic'], 'time_ms' => 0, 'count' => 0, 'cycles' => [], 'elements' => []];
            $reasons[$c['value_id']]['time_ms'] += $r['duration_ms'];
            $reasons[$c['value_id']]['count']++;
            if ($r['cycle_no'] !== null) {
                $reasons[$c['value_id']]['cycles'][$r['observer_id'].'#'.$r['cycle_no']] = true;
            }
            $reasons[$c['value_id']]['elements'][$r['element']] = true;
        }
        uasort($reasons, fn ($a, $b) => $b['time_ms'] <=> $a['time_ms']);
        $cycleCount = count($cycles);
        $lost = array_sum(array_column($reasons, 'time_ms'));

        return [
            'total_s' => self::s($total),
            'delay_s' => self::s($lost),
            'delay_share' => $total ? round($lost / $total, 4) : null,
            'cycle_count' => $cycleCount,
            'reasons' => array_values(array_map(fn ($x) => [
                'value_id' => $x['value_id'], 'code' => $x['code'], 'label' => $x['label'], 'semantic' => $x['semantic'],
                'time_s' => self::s($x['time_ms']), 'count' => $x['count'], 'mean_s' => self::s($x['time_ms'] / $x['count']),
                'share_of_delay' => $lost ? round($x['time_ms'] / $lost, 4) : null,
                'cycles_affected' => count($x['cycles']),
                'cycle_frequency' => $cycleCount ? round(count($x['cycles']) / $cycleCount, 4) : null,
                'elements' => array_map(fn ($k) => $data->elementRef($k), array_keys($x['elements'])),
            ], $reasons)),
        ];
    }

    // ---- Comparison ------------------------------------------------------------------------

    /** @return array<string, mixed> */
    public function comparison(StudyDataset $data, array $options = []): array
    {
        $dimension = (string) ($options['dimension'] ?? 'operator');
        if (! isset(self::DIMENSIONS[$dimension])) {
            $dimension = 'operator';
        }
        $col = self::DIMENSIONS[$dimension];

        $elements = [];
        foreach ($data->byElement() as $key => $rows) {
            $groups = [];
            foreach ($rows as $r) {
                if ($r[$col] !== null) {
                    $groups[$r[$col]][] = (float) $r['duration_ms'];
                }
            }
            if (count($groups) < 2) {
                continue;
            }
            ksort($groups);
            $groupOut = [];
            foreach ($groups as $id => $vals) {
                $groupOut[] = ['id' => $id, 'label' => $this->label($dimension, $id), 'n' => count($vals), 'stats' => self::secondsStats(DescriptiveStats::of($vals)), 'comparable' => count($vals) >= WelchTest::MIN_GROUP];
            }
            $pairs = [];
            $ids = array_keys($groups);
            for ($i = 0; $i < count($ids) && $i < 8; $i++) {
                for ($j = $i + 1; $j < count($ids) && $j < 8; $j++) {
                    $t = WelchTest::compare($groups[$ids[$i]], $groups[$ids[$j]]);
                    $ma = array_sum($groups[$ids[$i]]) / count($groups[$ids[$i]]);
                    $mb = array_sum($groups[$ids[$j]]) / count($groups[$ids[$j]]);
                    $pairs[] = [
                        'a' => ['id' => $ids[$i], 'label' => $this->label($dimension, $ids[$i])],
                        'b' => ['id' => $ids[$j], 'label' => $this->label($dimension, $ids[$j])],
                        'difference_s' => self::s($ma - $mb),
                        'difference_pct' => $mb ? round(($ma - $mb) / $mb, 4) : null,
                        'p_value' => $t['p'] !== null ? round($t['p'], 4) : null,
                        'comparable' => $t['comparable'],
                        'verdict' => $t['verdict'],
                    ];
                }
            }
            $elements[] = ['element' => $data->elementRef($key), 'groups' => $groupOut, 'pairs' => $pairs];
        }

        return ['dimension' => $dimension, 'minimum_per_group' => WelchTest::MIN_GROUP, 'elements' => $elements];
    }

    // ---- Work sampling ---------------------------------------------------------------------

    /** @return array<string, mixed> */
    public function sampling(StudyDataset $data): array
    {
        $confidence = (float) $data->setting('confidence', 0.95);
        $error = (float) $data->setting('accuracy_target', 0.05);
        $scheme = ClassificationScheme::SAMPLING_CATEGORY;
        $n = 0;
        $counts = [];
        foreach ($data->rows as $r) {
            $c = StudyDataset::classOf($r, $scheme) ?? StudyDataset::classOf($r, ClassificationScheme::OBSERVATION_TYPE);
            if (! $c) {
                continue;
            }
            $n++;
            $counts[$c['value_id']] ??= ['value_id' => $c['value_id'], 'code' => $c['code'], 'label' => $c['label'], 'semantic' => $c['semantic'], 'count' => 0];
            $counts[$c['value_id']]['count']++;
        }
        uasort($counts, fn ($a, $b) => $b['count'] <=> $a['count']);

        $categories = [];
        $maxRequired = 0;
        foreach ($counts as $c) {
            $w = ProportionStats::wilson($c['count'], $n, $confidence);
            $required = SampleSize::forProportion($w['p'], $error, $confidence);
            $maxRequired = max($maxRequired, $required);
            $categories[] = $c + ['proportion' => round($w['p'], 4), 'ci_low' => round($w['low'], 4), 'ci_high' => round($w['high'], 4), 'required_n' => $required];
        }
        $working = array_sum(array_map(fn ($c) => $c['semantic'] === 'work' || in_array($c['semantic'], ['value_added', 'business_value_added'], true) ? $c['count'] : 0, $counts));
        $ws = ProportionStats::wilson($working, $n, $confidence);
        // Shares by what the category means (semantics), so tenants can name categories freely.
        $groupCounts = array_fill_keys(array_keys(self::SAMPLING_GROUPS), 0);
        foreach ($counts as $c) {
            $groupCounts[self::samplingGroup($c['semantic'])] += $c['count'];
        }
        $shares = [];
        foreach ($groupCounts as $g => $count) {
            $w = ProportionStats::wilson($count, $n, $confidence);
            $shares[$g] = $n ? ['count' => $count, 'p' => round($w['p'], 4), 'ci_low' => round($w['low'], 4), 'ci_high' => round($w['high'], 4)] : null;
        }
        $busy = $groupCounts['productive'] + $groupCounts['support'];
        $us = ProportionStats::wilson($busy, $n, $confidence);

        $plan = DB::table('sampling_plans')->where('study_id', $data->study->id)->latest('created_at')->first();
        $slots = $plan ? DB::table('sampling_slots')->where('plan_id', $plan->id)->selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status')->all() : [];

        return [
            'samples' => $n,
            'confidence' => $confidence,
            'absolute_error' => $error,
            'required_n' => $maxRequired,
            'more_needed' => max(0, $maxRequired - $n),
            'working_share' => $n ? ['p' => round($ws['p'], 4), 'ci_low' => round($ws['low'], 4), 'ci_high' => round($ws['high'], 4)] : null,
            'utilisation' => $n ? ['p' => round($us['p'], 4), 'ci_low' => round($us['low'], 4), 'ci_high' => round($us['high'], 4)] : null,
            'shares' => $shares,
            'categories' => $categories,
            'slots' => ['due' => (int) ($slots['due'] ?? 0), 'captured' => (int) ($slots['captured'] ?? 0), 'missed' => (int) ($slots['missed'] ?? 0)],
        ];
    }

    // ---- Sample size -----------------------------------------------------------------------

    /** @return array<string, mixed> */
    public function sampleSize(StudyDataset $data): array
    {
        $accuracy = (float) $data->setting('accuracy_target', 0.05);
        $confidence = (float) $data->setting('confidence', 0.95);
        $out = [];
        foreach ($data->byElement() as $key => $rows) {
            $s = DescriptiveStats::of(array_column($rows, 'duration_ms'));
            $size = SampleSize::forMean($s['n'], $s['mean'], $s['sd'], $accuracy, $confidence);
            $out[] = ['element' => $data->elementRef($key)] + $size + ['message' => self::sampleMessage($size, $accuracy, $confidence)];
        }
        // Elements in scope that nobody has observed yet.
        foreach ($data->elements as $key => $e) {
            if (! in_array($key, array_column(array_column($out, 'element'), 'key'), true) && $e['order'] < 10_000 && empty($data->filters['element'])) {
                $out[] = ['element' => $data->elementRef($key), 'required' => null, 'have' => 0, 'more_needed' => null, 'enough' => false, 'message' => 'Not observed yet.'];
            }
        }

        return ['accuracy_target' => $accuracy, 'confidence' => $confidence, 'elements' => $out, 'enough_overall' => $out !== [] && ! in_array(false, array_map(fn ($e) => $e['enough'] === true, $out), true)];
    }

    /**
     * Bottleneck identification. A *measured* bottleneck needs evidence of a capacity limit:
     * a stated demand that drives a step's utilisation to 85 % or more, or separate stations
     * (equipment or locations) where one step's capacity is the lowest. Otherwise the steps
     * that stand out (largest share, long waits in front, high variation) are only
     * *potential* bottlenecks. AI suggestions are returned separately and labelled.
     *
     * @return array<string, mixed>
     */
    public function bottleneck(StudyDataset $data): array
    {
        $demand = $data->setting('demand_per_hour');
        $demand = $demand !== null ? (float) $demand : null;
        $stations = [];
        $totalMean = 0.0;
        foreach ($data->byElement() as $key => $rows) {
            $s = DescriptiveStats::of(array_column($rows, 'duration_ms'));
            $wait = array_sum(array_map(fn ($r) => StudyDataset::hasSemantic($r, ['waiting', 'delay', 'idle']) ? $r['duration_ms'] : 0, $rows));
            $places = count(array_unique(array_filter(array_map(fn ($r) => $r['equipment_id'] ?? $r['location_id'] ?? null, $rows))));
            $mean = $s['mean'] / 1000;
            $totalMean += $mean;
            $stations[$key] = [
                'element' => $data->elementRef($key), 'n' => $s['n'], 'mean_s' => round($mean, 3), 'cv' => $s['cv'] !== null ? round($s['cv'], 4) : null,
                'capacity_per_hour' => $mean > 0 ? round(3600 / $mean, 2) : null,
                'utilisation' => $demand !== null && $mean > 0 ? round($demand * $mean / 3600, 4) : null,
                'waiting_s' => self::s($wait), 'places' => $places,
            ];
        }
        foreach ($stations as &$st) {
            $st['share'] = $totalMean > 0 ? round($st['mean_s'] / $totalMean, 4) : null;
        }
        unset($st);
        uasort($stations, fn ($a, $b) => $b['mean_s'] <=> $a['mean_s']);

        $separateStations = count(array_filter($stations, fn ($s) => $s['places'] > 0)) >= 2;
        $measured = [];
        $potential = [];
        foreach ($stations as $key => $st) {
            $first = $key === array_key_first($stations);
            if ($demand !== null && ($st['utilisation'] ?? 0) >= 0.85) {
                $measured[] = $st + ['basis' => 'measured', 'reason' => 'At the stated demand of '.rtrim(rtrim(number_format($demand, 2), '0'), '.').' per hour this step is '.round($st['utilisation'] * 100, 1).' % utilised.'];
            } elseif ($first && $separateStations && count($stations) >= 2) {
                $measured[] = $st + ['basis' => 'measured', 'reason' => 'Lowest capacity of the separate stations observed ('.$st['capacity_per_hour'].' per hour).'];
            } else {
                $reasons = [];
                if ($first && ($st['share'] ?? 0) >= 0.3) {
                    $reasons[] = 'largest share of the work content ('.round($st['share'] * 100, 1).' %)';
                }
                if ($st['mean_s'] > 0 && $st['waiting_s'] >= 0.2 * $st['mean_s'] * $st['n']) {
                    $reasons[] = 'long waiting recorded at this step ('.$st['waiting_s'].' s)';
                }
                if (($st['cv'] ?? 0) >= 0.25 && $st['n'] >= 5) {
                    $reasons[] = 'high variation (CV '.round($st['cv'] * 100, 1).' %)';
                }
                if ($reasons) {
                    $potential[] = $st + ['basis' => 'potential', 'reason' => ucfirst(implode('; ', $reasons)).'.'];
                }
            }
        }

        $ai = \App\Modules\Analysis\Models\StudyPattern::query()->where('study_id', $data->study->id)->where('detector', 'bottleneck')->whereNotNull('explanation')->get()
            ->map(fn ($p) => ['pattern_id' => $p->id, 'title' => $p->title, 'explanation' => $p->explanation, 'basis' => 'ai_suggested', 'label' => 'AI-suggested — not confirmed'])->values()->all();

        return [
            'demand_per_hour' => $demand,
            'stations' => array_values($stations),
            'measured' => $measured,
            'potential' => $potential,
            'ai_suggested' => $ai,
            'note' => $demand === null ? 'Set the demand per hour on the study to test capacity against demand; until then only potential bottlenecks can be flagged unless steps run on separate stations.' : null,
        ];
    }

    /** Headline numbers for dashboards, KPIs and AI context. */
    public function summary(StudyDataset $data): array
    {
        $method = $data->study->method;
        $cycle = in_array($method, ['work_sampling', 'process', 'oee'], true) ? null : $this->cycle($data);
        $value = $this->value($data);
        $motion = $this->motion($data);
        $time = $this->time($data);
        $size = $this->sampleSize($data);
        $process = $method === 'process' ? app(ProcessStudyAnalysis::class)->analyse($data) : null;
        $sampling = $method === 'work_sampling' ? $this->sampling($data) : null;
        $smed = $method === 'smed' ? app(ChangeoverStudyAnalysis::class)->analyse($data) : null;
        $line = $method === 'line_balancing' ? app(LineBalanceStudyAnalysis::class)->analyse($data) : null;
        $oee = $method === 'oee' ? app(OeeStudyAnalysis::class)->analyse($data) : null;

        return [
            'methodology' => ['key' => $method, 'code' => \App\Modules\Methodology\MethodologyRegistry::find($method)?->code(), 'name' => \App\Modules\Methodology\MethodologyRegistry::find($method)?->name()],
            'observation_count' => count($data->rows),
            'cycle_mean_s' => $cycle['stats']['mean_s'] ?? null,
            'cycle_median_s' => $cycle['stats']['median_s'] ?? null,
            'cycles_complete' => $cycle['cycles_complete'] ?? 0,
            'cycle_cv' => $cycle['stats']['cv'] ?? null,
            'va_share' => $value['split']['va']['share'],
            'nva_share' => $value['split']['nva']['share'],
            'waiting_share' => $motion['waiting_share'],
            'walking_share' => $motion['walking_share'],
            'outlier_count' => array_sum(array_map(fn ($e) => count($e['outliers']), $time['elements'])),
            'suspect_count' => array_sum(array_column($time['elements'], 'suspect_count')),
            'elements_observed' => count($time['elements']),
            'elements_enough' => count(array_filter($size['elements'], fn ($e) => $e['enough'] === true)),
            'standard_time_s' => $time['elements'] && ! in_array($method, ['process', 'oee'], true) ? round(array_sum(array_map(fn ($e) => $e['standard_time']['standard_s'] ?? 0, $time['elements'])), 3) : null,
            'distance_per_cycle_m' => $motion['distance_per_cycle_m'],
            'cases' => $process['cases'] ?? null,
            'lead_time_mean_s' => $process['lead_time_s']['mean'] ?? null,
            'process_efficiency' => $process['efficiency'] ?? null,
            'handoffs_mean' => $process['handoffs']['mean'] ?? null,
            'rework_mean' => $process['rework']['mean'] ?? null,
            'utilisation' => $sampling['utilisation']['p'] ?? null,
            'samples' => $sampling['samples'] ?? null,
            'changeovers' => $smed['changeovers'] ?? null,
            'changeover_mean_s' => $smed['changeover_stats']['mean_s'] ?? null,
            'internal_s' => $smed['current']['internal_s'] ?? null,
            'proposed_internal_s' => $smed['proposed']['internal_s'] ?? null,
            'internal_reduction_share' => $smed['internal_reduction_share'] ?? null,
            'unclassified_elements' => $smed !== null ? count($smed['unclassified']) : null,
            'takt_s' => $line['takt_s'] ?? null,
            'line_cycle_time_s' => $line['current']['cycle_time_s'] ?? null,
            'balance_efficiency' => $line['current']['efficiency'] ?? null,
            'bottleneck_station' => $line['current']['bottleneck'] ?? null,
            'min_stations' => $line['min_stations'] ?? null,
            'proposed_stations' => $line['proposal']['metrics']['stations'] ?? null,
            'oee' => $oee['oee'] ?? null,
            'availability' => $oee['availability'] ?? null,
            'performance' => $oee['performance'] ?? null,
            'quality' => $oee['quality'] ?? null,
            'oee_target' => $oee['target'] ?? null,
            'good_units' => $oee['units']['good'] ?? null,
            'breakdowns' => $oee['reliability']['breakdowns'] ?? null,
        ];
    }

    // ---- Helpers ---------------------------------------------------------------------------

    public function label(string $dimension, ?string $id): string
    {
        if ($id === null) {
            return 'Not recorded';
        }
        // One instance can outlive a tenant switch (scoped owners, seeders, CLI): cache per tenant.
        $tenant = app(\App\Support\Tenancy\TenantContext::class)->id() ?? '-';
        if (($this->labelsTenant ?? null) !== $tenant) {
            $this->labels = [];
            $this->labelsTenant = $tenant;
        }
        if (! isset($this->labels[$dimension])) {
            $this->labels[$dimension] = match ($dimension) {
                // Operators are identified by code in analysis; names stay in the operator register.
                'operator' => DB::table('operators')->pluck('code', 'id')->all(),
                'shift' => DB::table('shifts')->pluck('name', 'id')->all(),
                'batch' => DB::table('batches')->pluck('batch_no', 'id')->all(),
                'observer' => DB::table('users')->pluck('name', 'id')->all(),
                'equipment' => DB::table('equipment')->selectRaw("id, code || ' ' || name as l")->pluck('l', 'id')->all(),
                'team' => DB::table('teams')->pluck('name', 'id')->all(),
                'location' => DB::table('locations')->selectRaw("id, code || ' ' || name as l")->pluck('l', 'id')->all(),
                default => [],
            };
        }

        return (string) ($this->labels[$dimension][$id] ?? 'Unknown');
    }

    public static function s(int|float|null $ms): ?float
    {
        return $ms === null ? null : round($ms / 1000, 3);
    }

    private static function iso(string $ts): string
    {
        return \Carbon\CarbonImmutable::parse($ts)->toIso8601String();
    }

    /** @return array<string, mixed> */
    public static function secondsStats(array $s): array
    {
        $out = ['n' => $s['n']];
        foreach (['sum', 'mean', 'median', 'min', 'max', 'range', 'sd', 'p10', 'p85', 'p90'] as $k) {
            $out[$k.'_s'] = self::s($s[$k]);
        }
        $out['cv'] = $s['cv'] !== null ? round($s['cv'], 4) : null;

        return $out;
    }

    /** @return array<string, mixed> */
    private static function secondsStandard(array $std): array
    {
        return [
            'n' => $std['n'],
            'observed_s' => self::s($std['observed_ms']),
            'rating_enabled' => $std['rating_enabled'],
            'rating_method' => $std['rating_method'],
            'rated_count' => $std['rated_count'],
            'average_rating' => $std['average_rating'] !== null ? round($std['average_rating'], 1) : null,
            'normal_s' => self::s($std['normal_ms']),
            'allowance_method' => $std['allowance_method'],
            'allowance_percent' => $std['allowance_percent'],
            'allowance_seconds' => $std['allowance_seconds'],
            'allowance_s' => self::s($std['allowance_ms']),
            'standard_s' => self::s($std['standard_ms']),
            'standard_ms' => $std['standard_ms'] !== null ? (int) round($std['standard_ms']) : null,
        ];
    }

    /** @return array<string, float|null> */
    private static function box(array $durations, array $outliers): array
    {
        if ($durations === []) {
            return ['min_s' => null, 'q1_s' => null, 'median_s' => null, 'q3_s' => null, 'max_s' => null];
        }
        $inside = array_values(array_diff_key($durations, $outliers['outliers']));
        $inside = $inside ?: array_values($durations);
        sort($inside);
        $all = array_values($durations);
        sort($all);

        return [
            'min_s' => self::s($inside[0]),
            'q1_s' => self::s(DescriptiveStats::percentileSorted(array_map('floatval', $all), 25)),
            'median_s' => self::s(DescriptiveStats::percentileSorted(array_map('floatval', $all), 50)),
            'q3_s' => self::s(DescriptiveStats::percentileSorted(array_map('floatval', $all), 75)),
            'max_s' => self::s($inside[count($inside) - 1]),
        ];
    }

    private static function sampleMessage(array $size, float $accuracy, float $confidence): string
    {
        $target = sprintf('±%s %% at %s %% confidence', rtrim(rtrim(number_format($accuracy * 100, 1), '0'), '.'), rtrim(rtrim(number_format($confidence * 100, 1), '0'), '.'));

        return match (true) {
            $size['required'] === null => 'At least 2 observations with variation are needed to estimate the sample size.',
            $size['enough'] => "Enough data for {$target}.",
            default => "{$size['more_needed']} more ".($size['more_needed'] === 1 ? 'cycle' : 'cycles')." needed for {$target}.",
        };
    }
}
