<?php

namespace App\Modules\Kpi\Services;

use App\Modules\Analysis\Services\StudyDataset;
use App\Modules\Engagement\Models\Project;
use App\Modules\Engagement\Models\Study;
use App\Modules\Kpi\Formula\FormulaEvaluator;
use App\Modules\Kpi\Formula\FormulaParser;
use App\Modules\Kpi\Models\KpiDefinition;
use App\Modules\Kpi\Models\KpiValue;
use Illuminate\Support\Collection;

/**
 * Computes KPI values for studies and projects from the analysis inputs, applies the
 * definition's thresholds, and keeps history (a new value row only when inputs change).
 */
final class KpiService
{
    /** Project KPIs roll up reviewed studies only, so customers never see unchecked data. */
    public const PROJECT_STUDY_STATUSES = Study::RESULTS_PUBLISHED;

    public static function status(?float $value, KpiDefinition $def): string
    {
        if ($value === null) {
            return 'no_data';
        }
        $t = $def->target;
        $w = $def->warning;
        $c = $def->critical;

        return match ($def->direction) {
            'lower_is_better' => match (true) {
                $c !== null && $value >= $c => 'critical',
                $w !== null && $value >= $w => 'warning',
                $w === null && $c === null && $t !== null && $value > $t => 'warning',
                default => 'ok',
            },
            'higher_is_better' => match (true) {
                $c !== null && $value <= $c => 'critical',
                $w !== null && $value <= $w => 'warning',
                $w === null && $c === null && $t !== null && $value < $t => 'warning',
                default => 'ok',
            },
            // Band: warning and critical are allowed deviations from the target.
            'target_band' => match (true) {
                $t === null => 'ok',
                $c !== null && abs($value - $t) >= $c => 'critical',
                $w !== null && abs($value - $t) >= $w => 'warning',
                default => 'ok',
            },
        };
    }

    /**
     * Evaluate one formula against inputs; returns the value and the inputs it used.
     *
     * @param  array<string, mixed>  $inputs
     * @return array{value: float|null, used: array<string, mixed>}
     */
    public static function evaluate(string $formula, array $inputs): array
    {
        $ast = FormulaParser::parse($formula);
        $used = [];
        foreach (FormulaParser::variables($ast) as $var) {
            $v = $inputs[$var] ?? null;
            $used[$var] = is_array($v) ? ['count' => count($v), 'values' => array_map(fn ($x) => round($x, 3), array_slice($v, 0, 200))] : ($v === null ? null : round((float) $v, 6));
        }
        $value = FormulaEvaluator::evaluate($ast, $inputs);

        return ['value' => $value === null ? null : round($value, 6), 'used' => $used];
    }

    /** @return Collection<int, KpiValue> */
    public function computeForStudy(Study $study): Collection
    {
        $dataset = new StudyDataset($study);

        return $this->computeScope('study', $study->id, [$dataset], [$study->method]);
    }

    /** @return Collection<int, KpiValue> */
    public function computeForProject(Project $project): Collection
    {
        $datasets = Study::query()->where('project_id', $project->id)->whereIn('status', self::PROJECT_STUDY_STATUSES)->get()
            ->map(fn (Study $s) => new StudyDataset($s))->all();

        return $this->computeScope('project', $project->id, $datasets, array_values(array_unique(array_map(fn ($d) => $d->study->method, $datasets))));
    }

    /**
     * @param  list<StudyDataset>  $datasets
     * @return Collection<int, KpiValue>
     */
    private function computeScope(string $scopeType, string $scopeId, array $datasets, array $methods = []): Collection
    {
        $definitions = KpiDefinition::query()->where('active', true)->orderBy('sort_order')->get()
            ->filter(fn (KpiDefinition $d) => $methods === [] || collect($methods)->contains(fn ($m) => $d->appliesTo($m)));
        $cache = [];
        $out = collect();
        foreach ($definitions as $def) {
            $filterKey = json_encode($def->filters ?: []);
            $inputs = $cache[$filterKey] ??= KpiInputs::compute($datasets, $def->filters ?: []);
            try {
                $r = self::evaluate($def->formula, $inputs);
            } catch (\App\Modules\Kpi\Formula\FormulaError) {
                continue; // definitions are validated on save; a stale invalid one is skipped
            }
            $status = self::status($r['value'], $def);
            $hash = hash('sha256', json_encode([$r['value'], $r['used'], $def->formula, $def->target, $def->warning, $def->critical, $def->direction]));

            $latest = KpiValue::query()->where('kpi_definition_id', $def->id)->where('scope_type', $scopeType)->where('scope_id', $scopeId)->latest('computed_at')->orderByDesc('id')->first();
            if ($latest && $latest->inputs_hash === $hash) {
                $out->push($latest);

                continue;
            }
            $out->push(KpiValue::create([
                'kpi_definition_id' => $def->id,
                'scope_type' => $scopeType,
                'scope_id' => $scopeId,
                'value' => $r['value'],
                'status' => $status,
                'inputs' => $r['used'],
                'inputs_hash' => $hash,
                'computed_at' => now(),
            ]));
        }

        return $out;
    }

    /**
     * Latest value per definition for a scope, with the previous value for the trend.
     *
     * @return list<array<string, mixed>>
     */
    public function latest(string $scopeType, string $scopeId, bool $hideNoData = false): array
    {
        $method = $scopeType === 'study' ? \App\Modules\Engagement\Models\Study::query()->whereKey($scopeId)->value('method') : null;
        $definitions = KpiDefinition::query()->where('active', true)->orderBy('sort_order')->orderBy('name')->get()
            ->filter(fn (KpiDefinition $d) => $method === null || $d->appliesTo($method));
        $values = KpiValue::query()->where('scope_type', $scopeType)->where('scope_id', $scopeId)
            ->orderByDesc('computed_at')->orderByDesc('id')->get()->groupBy('kpi_definition_id');

        $out = [];
        foreach ($definitions as $def) {
            $history = $values[$def->id] ?? collect();
            $current = $history->first();
            if ($hideNoData && (! $current || $current->value === null)) {
                continue;
            }
            $previous = $history->first(fn ($v) => $v->id !== $current?->id && $v->value !== null);
            $out[] = [
                'definition' => self::definitionArray($def),
                'value' => $current?->value,
                'status' => $current?->status ?? 'no_data',
                'variance' => $current?->value !== null && $def->target !== null ? round($current->value - $def->target, 6) : null,
                'previous' => $previous?->value,
                'trend' => $current?->value !== null && $previous ? ($current->value <=> $previous->value) : null,
                'inputs' => $current?->inputs ?? [],
                'computed_at' => $current?->computed_at?->toIso8601String(),
                'history' => $history->take(20)->reverse()->values()->map(fn ($v) => ['value' => $v->value, 'computed_at' => $v->computed_at->toIso8601String()])->all(),
                'value_id' => $current?->id,
            ];
        }

        return $out;
    }

    /** @return array<string, mixed> */
    public static function definitionArray(KpiDefinition $d): array
    {
        return [
            'id' => $d->id, 'code' => $d->code, 'name' => $d->name, 'description' => $d->description, 'unit' => $d->unit,
            'formula' => $d->formula, 'aggregation' => $d->aggregation, 'frequency' => $d->frequency, 'direction' => $d->direction,
            'target' => $d->target, 'warning' => $d->warning, 'critical' => $d->critical, 'display_format' => $d->display_format,
            'filters' => (object) ($d->filters ?: []), 'active' => $d->active, 'sort_order' => $d->sort_order,
            'template_key' => $d->template_key, 'is_customised' => (bool) $d->is_customised,
            'methodologies' => $d->methodologies ?? [], 'industries' => $d->industries ?? [], 'data_source' => $d->data_source,
        ];
    }
}
