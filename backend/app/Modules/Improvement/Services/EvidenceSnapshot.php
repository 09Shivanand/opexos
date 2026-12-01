<?php

namespace App\Modules\Improvement\Services;

use App\Modules\Analysis\Models\StudyPattern;
use App\Modules\Analysis\Services\AnalysisCache;
use App\Modules\Analysis\Services\StudyAnalysisService;
use App\Modules\Engagement\Models\Study;
use App\Modules\Improvement\Models\Finding;
use App\Modules\Kpi\Models\KpiValue;
use App\Modules\Observation\Models\Observation;
use App\Modules\Observation\Models\ObservationAttachment;
use App\Support\Exceptions\DomainRuleViolation;

/**
 * Freezes what a piece of evidence shows at the moment it is linked to a finding. Values are
 * always read on the server from the study's own data; nothing the client sends is stored as
 * a figure.
 *
 * Metric keys address a figure in an analysis view:
 *   "{kind}:{path}"           e.g. time:elements[RC-03].stats.mean_s
 *   "comparison/{dim}:{path}" e.g. comparison/operator:elements[RC-03].pairs[0].p_value
 * A bracket selects a list item by element key or code, value id or code, id, or position.
 */
final class EvidenceSnapshot
{
    public function __construct(private readonly AnalysisCache $analysis) {}

    /** @return array<string, mixed> */
    public function make(Finding $finding, string $type, ?string $referenceId, ?string $metricKey): array
    {
        $study = Study::query()->findOrFail($finding->study_id);

        return match ($type) {
            'observation' => $this->observation($study, $referenceId),
            'attachment' => $this->attachment($study, $referenceId),
            'kpi_value' => $this->kpiValue($study, $referenceId),
            'pattern' => $this->pattern($study, $referenceId),
            'metric' => $this->metric($study, (string) $metricKey),
        };
    }

    /** @return array<string, mixed> */
    private function observation(Study $study, ?string $id): array
    {
        $o = Observation::query()->with(['processNode', 'studyElement', 'operator', 'batch', 'classifications.value', 'classifications.scheme'])
            ->where('study_id', $study->id)->find($id);
        if (! $o) {
            throw new DomainRuleViolation('That observation does not belong to this study.', 'evidence_out_of_scope');
        }

        return [
            'observation_id' => $o->id,
            'status' => $o->status,
            'data_quality' => $o->data_quality,
            'element' => $o->processNode?->code ? "{$o->processNode->code} {$o->processNode->name}" : ($o->studyElement?->name ?? $o->processNode?->name),
            'cycle_no' => $o->cycle_no,
            'started_at' => $o->started_at->toIso8601String(),
            'duration_s' => round($o->duration_ms / 1000, 3),
            'performance_rating' => $o->performance_rating,
            'operator' => $o->operator?->code,
            'batch' => $o->batch?->batch_no,
            'classifications' => $o->classifications->whereIn('source', ['human', 'default'])->map(fn ($c) => ['scheme' => $c->scheme->name, 'value' => $c->value->label])->values()->all(),
            'notes' => $o->notes,
        ];
    }

    /** @return array<string, mixed> */
    private function attachment(Study $study, ?string $id): array
    {
        $a = ObservationAttachment::query()->with('file')->find($id);
        if (! $a || ! Observation::query()->where('study_id', $study->id)->whereKey($a->observation_id)->exists()) {
            throw new DomainRuleViolation('That attachment does not belong to this study.', 'evidence_out_of_scope');
        }

        return ['attachment_id' => $a->id, 'observation_id' => $a->observation_id, 'kind' => $a->kind, 'caption' => $a->caption, 'file_name' => $a->file?->original_name];
    }

    /** @return array<string, mixed> */
    private function kpiValue(Study $study, ?string $id): array
    {
        $v = KpiValue::query()->with('definition')->find($id);
        if (! $v || ! (($v->scope_type === 'study' && $v->scope_id === $study->id) || ($v->scope_type === 'project' && $v->scope_id === $study->project_id))) {
            throw new DomainRuleViolation('That KPI value does not belong to this study or its project.', 'evidence_out_of_scope');
        }

        return [
            'kpi_value_id' => $v->id, 'kpi' => $v->definition->name, 'code' => $v->definition->code, 'unit' => $v->definition->unit,
            'value' => $v->value, 'status' => $v->status, 'target' => $v->definition->target, 'scope' => $v->scope_type,
            'inputs' => $v->inputs, 'computed_at' => $v->computed_at->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private function pattern(Study $study, ?string $id): array
    {
        $p = StudyPattern::query()->where('study_id', $study->id)->find($id);
        if (! $p) {
            throw new DomainRuleViolation('That pattern does not belong to this study.', 'evidence_out_of_scope');
        }

        return ['pattern_id' => $p->id, 'detector' => $p->detector, 'title' => $p->title, 'statement' => $p->statement, 'figures' => $p->figures, 'evidence_refs' => $p->evidence_refs, 'detected_at' => $p->detected_at->toIso8601String()];
    }

    /** @return array<string, mixed> */
    public function metric(Study $study, string $key): array
    {
        if (! preg_match('/^([a-z-]+)(?:\/([a-z]+))?:(.+)$/', $key, $m) || ! in_array($m[1], StudyAnalysisService::KINDS, true)) {
            throw new DomainRuleViolation('Unknown metric. Use "{analysis}:{path}", for example "time:elements[RC-03].stats.mean_s".', 'invalid_metric_key');
        }
        [$kind, $option, $path] = [$m[1], $m[2] ?: null, $m[3]];
        $options = $kind === 'comparison' ? ['dimension' => $option ?? 'operator'] : [];
        $result = $this->analysis->get($study, $kind, [], $options);
        $data = $result['data'] ?? [];

        $value = $data;
        $context = null;
        foreach (self::segments($path) as [$name, $selector]) {
            if (! is_array($value) || ! array_key_exists($name, $value)) {
                throw new DomainRuleViolation("The analysis has no “{$name}” at this point of the path.", 'invalid_metric_key');
            }
            $value = $value[$name];
            if ($selector !== null) {
                $value = self::pick($value, $selector);
                $context = $value;
            }
        }
        if (is_array($value)) {
            throw new DomainRuleViolation('A metric must point at a single figure, not a group.', 'invalid_metric_key');
        }

        $label = null;
        if (is_array($context)) {
            $label = $context['element']['name'] ?? $context['label'] ?? $context['element']['code'] ?? null;
        }

        return [
            'metric_key' => $key,
            'analysis' => $kind,
            'option' => $option,
            'value' => $value,
            'context' => $label,
            'observation_count' => $data['observation_count'] ?? null,
            'input_hash' => $data['input_hash'] ?? null,
            'computed_at' => $result['computed_at'],
            'study_settings' => array_intersect_key($study->settings ?? [], array_flip(['rating_enabled', 'allowance_percent', 'accuracy_target', 'confidence', 'outlier_k'])),
        ];
    }

    /** @return list<array{0: string, 1: string|null}> */
    private static function segments(string $path): array
    {
        $out = [];
        foreach (explode('.', $path) as $part) {
            if (! preg_match('/^([a-z_]+)(?:\[([^\]]+)\])?$/', $part, $m)) {
                throw new DomainRuleViolation("“{$part}” is not a valid path segment.", 'invalid_metric_key');
            }
            $out[] = [$m[1], $m[2] ?? null];
        }

        return $out;
    }

    private static function pick(mixed $list, string $selector): mixed
    {
        if (! is_array($list) || ! array_is_list($list)) {
            throw new DomainRuleViolation("“[{$selector}]” can only select from a list.", 'invalid_metric_key');
        }
        if (ctype_digit($selector)) {
            return $list[(int) $selector] ?? throw new DomainRuleViolation("There is no item {$selector}.", 'invalid_metric_key');
        }
        $needle = mb_strtolower($selector);
        foreach ($list as $item) {
            $candidates = [$item['element']['key'] ?? null, $item['element']['code'] ?? null, $item['value_id'] ?? null, $item['code'] ?? null, $item['id'] ?? null, $item['label'] ?? null];
            foreach ($candidates as $c) {
                if ($c !== null && mb_strtolower((string) $c) === $needle) {
                    return $item;
                }
            }
        }

        throw new DomainRuleViolation("Nothing in the analysis matches “{$selector}”.", 'invalid_metric_key');
    }
}
