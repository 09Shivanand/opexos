<?php

namespace App\Modules\Intelligence\Capabilities;

use App\Modules\Configuration\Models\ClassificationScheme;
use App\Modules\Configuration\Models\ClassificationValue;
use App\Modules\Engagement\Models\Study;
use App\Modules\Identity\Models\User;
use App\Modules\Intelligence\Models\AiInteraction;
use App\Modules\Observation\Models\ObservationClassification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Suggests motion, delay-reason or observation-type values for submitted observations that
 * have none. Suggestions are stored with source "ai" and review_status "pending"; analysis
 * ignores them until a reviewer accepts one, which records a human classification.
 */
final class ClassificationSuggestions implements Capability
{
    public const SCHEMES = [ClassificationScheme::MOTION, ClassificationScheme::DELAY_REASON, ClassificationScheme::OBSERVATION_TYPE];

    public const CONFIDENCE = ['low' => 0.4, 'medium' => 0.7, 'high' => 0.9];

    public function name(): string
    {
        return 'classification';
    }

    public function context(Model $subject, array $params): array
    {
        /** @var Study $subject */
        $options = [];
        foreach (self::SCHEMES as $code) {
            $schemeId = $subject->settings['schemes'][$code] ?? ClassificationScheme::forCode($code)?->id;
            if (! $schemeId) {
                continue;
            }
            $options[$code] = ClassificationValue::query()->where('scheme_id', $schemeId)->where('active', true)->orderBy('sort_order')->get()
                ->map(fn ($v) => ['code' => $v->code, 'label' => $v->label, 'semantic' => $v->semantic, 'description' => $v->description])->all();
        }

        // Element medians from valid data, to express each duration relative to normal.
        $medians = DB::table('observations')->where('study_id', $subject->id)->where('status', 'submitted')->where('data_quality', '!=', 'excluded')
            ->selectRaw("coalesce(process_node_id::text, study_element_id::text) k, percentile_cont(0.5) within group (order by duration_ms) m")->groupBy('k')->pluck('m', 'k');

        $classified = DB::table('observation_classifications as oc')->join('classification_schemes as s', 's.id', '=', 'oc.scheme_id')
            ->whereIn('s.code', self::SCHEMES)->where(fn ($q) => $q->whereIn('oc.source', ['human', 'default'])->orWhere('oc.review_status', 'pending'))->select('oc.observation_id');
        $q = DB::table('observations as o')
            ->leftJoin('process_nodes as n', 'n.id', '=', 'o.process_node_id')->leftJoin('study_elements as e', 'e.id', '=', 'o.study_element_id')
            ->where('o.study_id', $subject->id)->where('o.status', 'submitted')->where('o.data_quality', '!=', 'excluded')
            ->whereNotIn('o.id', $classified)
            ->when(! empty($params['observation_ids']), fn ($w) => $w->whereIn('o.id', $params['observation_ids']))
            ->orderBy('o.started_at')
            ->get(['o.id', 'o.duration_ms', 'o.notes', 'o.tags', 'o.process_node_id', 'o.study_element_id', 'n.code', 'n.name as node_name', 'e.name as element_name']);

        $candidates = [];
        foreach ($q as $o) {
            $median = (float) ($medians[$o->process_node_id ?? $o->study_element_id] ?? 0);
            $ratio = $median > 0 ? round($o->duration_ms / $median, 1) : null;
            $tags = json_decode($o->tags ?? '[]', true) ?: [];
            if (trim((string) $o->notes) === '' && ! $tags && ($ratio === null || ($ratio < 2 && $ratio > 0.5))) {
                continue;
            }
            $candidates[] = [
                'ref' => "observation:{$o->id}", 'id' => $o->id,
                'element' => trim(($o->code ? $o->code.' ' : '').($o->node_name ?? $o->element_name)),
                'duration_s' => round($o->duration_ms / 1000, 1), 'element_median_s' => round($median / 1000, 1), 'ratio_to_median' => $ratio,
                'notes' => $o->notes ? mb_strimwidth($o->notes, 0, 500) : null, 'tags' => $tags,
            ];
            if (count($candidates) >= 50) {
                break;
            }
        }

        $examples = DB::table('observation_classifications as oc')->join('observations as o', 'o.id', '=', 'oc.observation_id')
            ->join('classification_schemes as s', 's.id', '=', 'oc.scheme_id')->join('classification_values as v', 'v.id', '=', 'oc.value_id')
            ->where('o.study_id', $subject->id)->where('oc.source', 'human')->whereIn('s.code', self::SCHEMES)->whereNotNull('o.notes')
            ->limit(20)->get(['o.notes', 's.code as scheme', 'v.code as value_code'])->map(fn ($r) => ['notes' => mb_strimwidth($r->notes, 0, 200), 'scheme' => $r->scheme, 'value_code' => $r->value_code])->all();

        return ['study' => ['ref' => "study:{$subject->id}", 'name' => $subject->name, 'method' => $subject->method], 'options' => $options, 'candidates' => $candidates, 'examples' => $examples];
    }

    public function check(array $output, array $context): array
    {
        $ids = array_column($context['candidates'], 'id');
        $errors = [];
        foreach ($output['suggestions'] ?? [] as $i => $s) {
            if (! in_array($s['observation_id'] ?? null, $ids, true)) {
                $errors[] = "/suggestions/{$i}: observation is not a candidate.";
            }
            if (! in_array($s['value_code'] ?? null, array_column($context['options'][$s['scheme'] ?? ''] ?? [], 'code'), true)) {
                $errors[] = "/suggestions/{$i}: value is not one of the configured options.";
            }
        }

        return $errors;
    }

    public function apply(AiInteraction $interaction, Model $subject, array $output, array $context, ?User $user): array
    {
        $created = [];
        $seen = [];
        foreach ($output['suggestions'] as $s) {
            $key = $s['observation_id'].'|'.$s['scheme'];
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $schemeId = $subject->settings['schemes'][$s['scheme']] ?? ClassificationScheme::forCode($s['scheme'])?->id;
            $valueId = ClassificationValue::query()->where('scheme_id', $schemeId)->where('code', $s['value_code'])->value('id');
            $c = ObservationClassification::create([
                'observation_id' => $s['observation_id'], 'scheme_id' => $schemeId, 'value_id' => $valueId, 'source' => 'ai',
                'confidence' => self::CONFIDENCE[$s['confidence']], 'reason' => mb_strimwidth($s['reason'], 0, 500),
                'ai_interaction_id' => $interaction->id, 'review_status' => 'pending',
            ]);
            $created[] = $c->id;
        }

        return ['classification_ids' => $created];
    }
}
