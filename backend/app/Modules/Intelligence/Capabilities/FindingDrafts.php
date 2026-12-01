<?php

namespace App\Modules\Intelligence\Capabilities;

use App\Modules\Analysis\Models\StudyPattern;
use App\Modules\Configuration\Models\ClassificationScheme;
use App\Modules\Configuration\Models\ClassificationValue;
use App\Modules\Engagement\Models\Study;
use App\Modules\Identity\Models\User;
use App\Modules\Improvement\Models\Finding;
use App\Modules\Improvement\Models\FindingEvidence;
use App\Modules\Improvement\Services\EvidenceSnapshot;
use App\Modules\Intelligence\Context\StudyContextBuilder;
use App\Modules\Intelligence\Models\AiInteraction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Drafts findings from detector patterns. Each draft is a normal finding with origin "ai"
 * and status "draft", owned by the person who asked; the cited patterns are linked as
 * evidence. Nothing is submitted: the person edits and submits through the usual review.
 */
final class FindingDrafts implements Capability
{
    public function __construct(private readonly StudyContextBuilder $study, private readonly EvidenceSnapshot $snapshots) {}

    public function name(): string
    {
        return 'findings';
    }

    public function context(Model $subject, array $params): array
    {
        $ctx = $this->study->build($subject);
        $wanted = $params['pattern_ids'] ?? null;
        $ctx['patterns'] = array_values(array_filter($ctx['patterns'], fn ($p) => $wanted ? in_array($p['id'], $wanted, true)
            : StudyPattern::query()->whereKey($p['id'])->where('status', 'open')->whereNull('finding_id')->exists()));
        foreach (['category_options' => ClassificationScheme::FINDING_CATEGORY, 'severity_options' => ClassificationScheme::SEVERITY] as $key => $code) {
            $scheme = ClassificationScheme::forCode($code);
            $ctx[$key] = $scheme ? ClassificationValue::query()->where('scheme_id', $scheme->id)->where('active', true)->orderBy('sort_order')->get()
                ->map(fn ($v) => ['code' => $v->code, 'label' => $v->label])->all() : [];
        }

        return $ctx;
    }

    public function check(array $output, array $context): array
    {
        $ids = array_column($context['patterns'], 'id');
        $errors = [];
        if (count($output['findings'] ?? []) > 5) {
            $errors[] = '/findings: at most 5 drafts.';
        }
        foreach ($output['findings'] ?? [] as $i => $f) {
            foreach ($f['pattern_ids'] ?? [] as $pid) {
                if (! in_array($pid, $ids, true)) {
                    $errors[] = "/findings/{$i}: cites a pattern that is not in the context.";
                }
            }
            if (($f['category_code'] ?? null) !== null && ! in_array($f['category_code'], array_column($context['category_options'], 'code'), true)) {
                $errors[] = "/findings/{$i}: unknown category.";
            }
            if (($f['severity_code'] ?? null) !== null && ! in_array($f['severity_code'], array_column($context['severity_options'], 'code'), true)) {
                $errors[] = "/findings/{$i}: unknown severity.";
            }
        }

        return $errors;
    }

    public function apply(AiInteraction $interaction, Model $subject, array $output, array $context, ?User $user): array
    {
        /** @var Study $subject */
        $value = function (string $scheme, ?string $code) {
            $s = $code ? ClassificationScheme::forCode($scheme) : null;

            return $s ? ClassificationValue::query()->where('scheme_id', $s->id)->where('code', $code)->value('id') : null;
        };
        $ids = [];
        DB::transaction(function () use ($output, $subject, $interaction, $user, $value, &$ids) {
            foreach ($output['findings'] as $f) {
                $finding = Finding::create([
                    'organization_id' => $subject->organization_id, 'project_id' => $subject->project_id, 'study_id' => $subject->id,
                    'title' => mb_strimwidth($f['title'], 0, 255), 'description' => $f['description'],
                    'category_value_id' => $value(ClassificationScheme::FINDING_CATEGORY, $f['category_code']),
                    'severity_value_id' => $value(ClassificationScheme::SEVERITY, $f['severity_code']),
                    'root_cause' => $f['root_cause_hypotheses'] ? "Possible causes to confirm:\n- ".implode("\n- ", $f['root_cause_hypotheses']) : null,
                    'origin' => 'ai', 'ai_interaction_id' => $interaction->id, 'created_by' => $user?->id, 'owner_id' => $user?->id,
                ]);
                foreach (array_unique($f['pattern_ids']) as $pid) {
                    FindingEvidence::create([
                        'finding_id' => $finding->id, 'type' => 'pattern', 'reference_id' => $pid,
                        'snapshot' => $this->snapshots->make($finding, 'pattern', $pid, null),
                        'note' => 'Linked by the AI draft; check before submitting.', 'created_by' => $user?->id,
                    ]);
                    StudyPattern::query()->whereKey($pid)->where('status', 'open')->update(['status' => 'converted', 'finding_id' => $finding->id, 'updated_at' => now()]);
                }
                $ids[] = $finding->id;
            }
        });

        return ['finding_ids' => $ids];
    }
}
