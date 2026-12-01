<?php

namespace App\Modules\Intelligence\Context;

use App\Modules\Analysis\Models\StudyPattern;
use App\Modules\Analysis\Services\StudyAnalysisService;
use App\Modules\Analysis\Services\StudyDataset;
use App\Modules\Engagement\Models\Study;
use App\Modules\Kpi\Models\KpiValue;
use App\Modules\Process\Models\ProcessNode;

/**
 * The facts AI may use about one study, each with a reference. Figures come from the
 * analysis service over valid observations; operators appear as codes only; observer and
 * user names are never included.
 */
final class StudyContextBuilder
{
    public function __construct(private readonly StudyAnalysisService $analysis, private readonly DomainContext $domain) {}

    /** @return array<string, mixed> */
    public function build(Study $study, bool $withPatterns = true): array
    {
        $data = new StudyDataset($study);
        $summary = $this->analysis->summary($data);
        $time = $this->analysis->time($data);
        $cycle = $this->analysis->cycle($data);
        $motion = $this->analysis->motion($data);
        $delays = $this->analysis->delays($data);
        $value = $this->analysis->value($data);
        $scope = $study->process_node_id ? ProcessNode::query()->find($study->process_node_id) : null;
        $pct = fn (?float $x) => $x === null ? null : round($x * 100, 1);

        $ctx = [
            'study' => [
                'ref' => "study:{$study->id}", 'code' => $study->code, 'name' => $study->name, 'method' => $study->method, 'status' => $study->status,
                'objective' => $study->objective, 'scope' => $study->scope, 'process' => $scope ? trim($scope->code.' '.$scope->name) : null,
                'rating_method' => $study->settings['rating_method'] ?? 'none', 'allowance_method' => $study->settings['allowance_method'] ?? 'percent',
                'allowance_percent' => (float) ($study->settings['allowance_percent'] ?? 0), 'allowance_seconds' => (float) ($study->settings['allowance_seconds'] ?? 0),
                // The registry tells the model how this methodology's figures are to be read.
                'methodology' => ['code' => $study->methodology()->code(), 'name' => $study->methodology()->name(), 'instructions' => $study->methodology()->aiInstructions()],
            ],
            'domain' => $this->domain->for($study->organization_id),
            'metrics' => array_values(array_filter([
                self::m('summary:observation_count', 'Valid observations', count($data->rows), null),
                self::m('cycle:cycles_complete', 'Complete cycles', $summary['cycles_complete'], null),
                self::m('cycle:stats.mean_s', 'Average cycle time', $summary['cycle_mean_s'], 's'),
                self::m('cycle:stats.cv', 'Cycle time variation (CV)', $pct($summary['cycle_cv']), '%'),
                self::m('value:split.va.share', 'Value-adding share of observed time', $pct($value['split']['va']['share']), '%'),
                self::m('value:split.bva.share', 'Business-value-adding share', $pct($value['split']['bva']['share']), '%'),
                self::m('value:split.nva.share', 'Non-value-adding share', $pct($value['split']['nva']['share']), '%'),
                self::m('motion:waiting_share', 'Waiting share of observed time', $pct($motion['waiting_share']), '%'),
                self::m('motion:walking_share', 'Walking and transport share', $pct($motion['walking_share']), '%'),
                self::m('motion:searching_share', 'Searching share', $pct($motion['searching_share']), '%'),
                self::m('delays:delay_share', 'Share of observed time with a delay reason', $pct($delays['delay_share']), '%'),
                self::m('summary:standard_time_s', 'Total standard time per cycle', $summary['standard_time_s'], 's'),
                // SMED: the analyst's internal/external classification and plan drive these.
                self::m('smed:changeover_stats.mean_s', 'Average changeover time', $summary['changeover_mean_s'], 's'),
                self::m('smed:current.internal_s', 'Machine-stopped (internal) time per changeover today', $summary['internal_s'], 's'),
                self::m('smed:proposed.internal_s', 'Internal time per changeover with the SMED plan', $summary['proposed_internal_s'], 's'),
                self::m('smed:internal_reduction_share', 'Planned reduction of internal time', $pct($summary['internal_reduction_share']), '%'),
                self::m('summary:unclassified_elements', 'Setup elements not yet classified internal/external', $summary['unclassified_elements'], null),
                // Line balancing.
                self::m('line-balance:takt_s', 'Takt time', $summary['takt_s'], 's'),
                self::m('line-balance:current.cycle_time_s', 'Line cycle time (largest station load) today', $summary['line_cycle_time_s'], 's'),
                self::m('line-balance:current.efficiency', 'Balance efficiency today', $pct($summary['balance_efficiency']), '%'),
                self::m('line-balance:min_stations', 'Theoretical minimum stations', $summary['min_stations'], null),
                self::m('line-balance:proposal.metrics.stations', 'Stations in the proposed balance', $summary['proposed_stations'], null),
                // OEE (performance depends on the stated ideal cycle time).
                self::m('oee:oee', 'OEE', $pct($summary['oee']), '%'),
                self::m('oee:availability', 'Availability', $pct($summary['availability']), '%'),
                self::m('oee:performance', 'Performance', $pct($summary['performance']), '%'),
                self::m('oee:quality', 'Quality rate', $pct($summary['quality']), '%'),
                self::m('oee:reliability.breakdowns', 'Breakdowns recorded', $summary['breakdowns'], null),
            ], fn ($x) => $x['value'] !== null)),
            'elements' => array_map(function ($e) use ($cycle, $pct) {
                $share = null;
                foreach ($cycle['contribution'] ?? [] as $c) {
                    if ($c['element']['key'] === $e['element']['key']) {
                        $share = $pct($c['share']);
                    }
                }

                return [
                    'ref' => "time:elements[{$e['element']['key']}]", 'code' => $e['element']['code'], 'name' => $e['element']['name'],
                    'observations' => $e['stats']['n'], 'mean_s' => $e['stats']['mean_s'], 'median_s' => $e['stats']['median_s'],
                    'cv_pct' => $pct($e['stats']['cv']), 'min_s' => $e['stats']['min_s'], 'max_s' => $e['stats']['max_s'], 'outliers' => count($e['outliers']),
                    'standard_s' => $e['standard_time']['standard_s'], 'share_of_cycle_pct' => $share,
                ];
            }, $time['elements']),
            'delays' => array_map(fn ($r) => [
                'ref' => "delays:reasons[{$r['value_id']}]", 'reason' => $r['label'], 'occurrences' => $r['count'], 'time_s' => $r['time_s'],
                'cycles_affected' => $r['cycles_affected'], 'cycle_share_pct' => $pct($r['cycle_frequency']),
            ], $delays['reasons']),
            'motions' => array_values(array_map(fn ($c) => [
                'ref' => 'motion:categories['.($c['value_id'] ?? 'unclassified').']', 'motion' => $c['label'], 'semantic' => $c['semantic'], 'time_s' => $c['time_s'], 'share_pct' => $pct($c['share']),
            ], array_filter($motion['categories'], fn ($c) => $c['value_id'] !== null))),
            'kpis' => KpiValue::query()->with('definition')->where('scope_type', 'study')->where('scope_id', $study->id)->whereNotNull('value')
                ->orderByDesc('computed_at')->orderByDesc('id')->get()->unique('kpi_definition_id')->map(fn (KpiValue $v) => [
                    'ref' => "kpi_value:{$v->id}", 'kpi' => $v->definition->name, 'value' => round($v->value, 2), 'unit' => $v->definition->unit,
                    'target' => $v->definition->target, 'status' => $v->status,
                ])->values()->all(),
        ];
        if ($withPatterns) {
            $ctx['patterns'] = StudyPattern::query()->where('study_id', $study->id)->where('status', '!=', 'dismissed')->orderByDesc('score')->limit(15)->get()
                ->map(fn (StudyPattern $p) => ['ref' => "pattern:{$p->id}", 'id' => $p->id, 'detector' => $p->detector, 'title' => $p->title, 'statement' => $p->statement, 'figures' => $p->figures, 'score' => round($p->score, 2)])->all();
        }

        return $ctx;
    }

    /** @return array{ref: string, label: string, value: int|float|null, unit: string|null} */
    private static function m(string $ref, string $label, int|float|null $value, ?string $unit): array
    {
        return ['ref' => $ref, 'label' => $label, 'value' => $value, 'unit' => $unit];
    }
}
