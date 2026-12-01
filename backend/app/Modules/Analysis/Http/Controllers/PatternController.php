<?php

namespace App\Modules\Analysis\Http\Controllers;

use App\Modules\Analysis\Models\StudyPattern;
use App\Modules\Analysis\Patterns\PatternDetector;
use App\Modules\Engagement\Models\Study;
use App\Support\Exceptions\DomainRuleViolation;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/** The Patterns panel: deterministic detector results, with any AI explanation labelled as such. */
final class PatternController
{
    public function __construct(private readonly PatternDetector $detector) {}

    public function index(Request $request, string $study): JsonResponse
    {
        $s = $this->study($study);
        Gate::authorize('analyse', $s);
        $patterns = $request->boolean('refresh') || ! StudyPattern::query()->where('study_id', $s->id)->exists()
            ? $this->detector->refresh($s)
            : StudyPattern::query()->where('study_id', $s->id)->orderByRaw("CASE status WHEN 'open' THEN 0 WHEN 'converted' THEN 1 ELSE 2 END")->orderByDesc('score')->get()->all();

        return ApiResponse::ok(array_map(fn (StudyPattern $p) => self::toArray($p), $patterns));
    }

    public function dismiss(Request $request, string $pattern): JsonResponse
    {
        $p = $this->pattern($pattern);
        $s = Study::query()->findOrFail($p->study_id);
        abort_unless($request->user()->hasPermission('findings.manage', $s->organization_id) && Gate::check('analyse', $s), 403);
        if ($p->status !== 'open') {
            throw new DomainRuleViolation('Only open patterns can be dismissed.', 'pattern_not_open');
        }
        $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']]);
        $p->forceFill(['status' => 'dismissed'])->save();

        return ApiResponse::ok(self::toArray($p), 'Pattern dismissed.');
    }

    public function reopen(Request $request, string $pattern): JsonResponse
    {
        $p = $this->pattern($pattern);
        $s = Study::query()->findOrFail($p->study_id);
        abort_unless($request->user()->hasPermission('findings.manage', $s->organization_id) && Gate::check('analyse', $s), 403);
        if ($p->status !== 'dismissed') {
            throw new DomainRuleViolation('Only dismissed patterns can be reopened.', 'pattern_not_dismissed');
        }
        $p->forceFill(['status' => 'open'])->save();

        return ApiResponse::ok(self::toArray($p), 'Pattern reopened.');
    }

    /** @return array<string, mixed> */
    public static function toArray(StudyPattern $p): array
    {
        return [
            'id' => $p->id, 'detector' => $p->detector, 'title' => $p->title, 'statement' => $p->statement, 'figures' => (object) $p->figures,
            'evidence_refs' => $p->evidence_refs, 'score' => $p->score, 'status' => $p->status, 'finding_id' => $p->finding_id,
            // AI text is returned separately and labelled, never merged into the measured statement.
            'ai' => $p->explanation ? ['explanation' => $p->explanation, 'hypotheses' => $p->hypotheses, 'ai_interaction_id' => $p->ai_interaction_id, 'label' => 'AI explanation — hypotheses, not verified'] : null,
            'detected_at' => $p->detected_at?->toIso8601String(),
        ];
    }

    private function study(string $id): Study
    {
        abort_unless(Str::isUuid($id), 404);

        return Study::query()->findOrFail($id);
    }

    private function pattern(string $id): StudyPattern
    {
        abort_unless(Str::isUuid($id), 404);

        return StudyPattern::query()->findOrFail($id);
    }
}
