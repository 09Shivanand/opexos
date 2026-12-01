<?php

namespace App\Modules\Observation\Http\Controllers;

use App\Modules\Configuration\Models\ClassificationValue;
use App\Modules\Engagement\Models\Study;
use App\Modules\Intelligence\Services\AiReviewRecorder;
use App\Modules\Observation\Actions\ReviseObservation;
use App\Modules\Observation\Models\Observation;
use App\Modules\Observation\Models\ObservationClassification;
use App\Support\Exceptions\DomainRuleViolation;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * The "Review AI suggestions" queue. Accepting (or changing) a suggestion records the
 * classification as a person's choice through a correction of the observation, so the raw
 * record, the suggestion and the decision all remain visible.
 */
final class AiSuggestionController
{
    public function __construct(private readonly ReviseObservation $revise, private readonly AiReviewRecorder $recorder) {}

    public function index(Request $request, string $study): JsonResponse
    {
        $s = $this->study($study);
        $this->authorizeReview($request, $s);
        $items = ObservationClassification::query()
            ->with(['scheme', 'value', 'observation.processNode', 'observation.studyElement'])
            ->where('source', 'ai')->where('review_status', 'pending')
            ->whereHas('observation', fn ($q) => $q->where('study_id', $s->id)->where('status', 'submitted'))
            ->orderBy('created_at')->limit(500)->get();

        return ApiResponse::ok($items->map(fn (ObservationClassification $c) => [
            'id' => $c->id,
            'observation' => [
                'id' => $c->observation_id, 'element' => $c->observation->processNode ? trim($c->observation->processNode->code.' '.$c->observation->processNode->name) : $c->observation->studyElement?->name,
                'duration_s' => round($c->observation->duration_ms / 1000, 1), 'notes' => $c->observation->notes, 'cycle_no' => $c->observation->cycle_no,
                'started_at' => $c->observation->started_at->toIso8601String(),
            ],
            'scheme' => ['id' => $c->scheme_id, 'code' => $c->scheme->code, 'name' => $c->scheme->name],
            'value' => ['id' => $c->value_id, 'code' => $c->value->code, 'label' => $c->value->label],
            'options' => ClassificationValue::query()->where('scheme_id', $c->scheme_id)->where('active', true)->orderBy('sort_order')->get(['id', 'code', 'label']),
            'confidence' => $c->confidence, 'reason' => $c->reason, 'ai_interaction_id' => $c->ai_interaction_id,
            'label' => 'AI suggestion — not reviewed',
        ])->values());
    }

    public function review(Request $request, string $suggestion): JsonResponse
    {
        abort_unless(Str::isUuid($suggestion), 404);
        $c = ObservationClassification::query()->findOrFail($suggestion);
        $o = Observation::query()->findOrFail($c->observation_id);
        $this->authorizeReview($request, $o->study);
        $data = $request->validate(['decision' => ['required', 'in:accept,reject'], 'value_id' => ['sometimes', 'uuid'], 'note' => ['nullable', 'string', 'max:500']]);

        return ApiResponse::ok($this->decide($c, $o, $data['decision'], $data['value_id'] ?? null, $data['note'] ?? null, $request), $data['decision'] === 'accept' ? 'Classification recorded.' : 'Suggestion rejected.');
    }

    /** Batch review with confirmation done in the UI; every item is still its own decision. */
    public function batch(Request $request, string $study): JsonResponse
    {
        $s = $this->study($study);
        $this->authorizeReview($request, $s);
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:200'], 'ids.*' => ['uuid'], 'decision' => ['required', 'in:accept,reject'], 'confirm' => ['accepted']]);
        $done = [];
        foreach (ObservationClassification::query()->whereIn('id', $data['ids'])->where('source', 'ai')->where('review_status', 'pending')->get() as $c) {
            $o = Observation::query()->find($c->observation_id);
            if (! $o || $o->study_id !== $s->id || $o->status !== 'submitted') {
                continue;
            }
            $done[] = $this->decide($c, $o, $data['decision'], null, null, $request);
        }

        return ApiResponse::ok(['reviewed' => count($done)], count($done).' suggestion(s) reviewed.');
    }

    /** @return array<string, mixed> */
    private function decide(ObservationClassification $c, Observation $o, string $decision, ?string $valueId, ?string $note, Request $request): array
    {
        if ($c->source !== 'ai' || $c->review_status !== 'pending') {
            throw new DomainRuleViolation('This suggestion was already reviewed.', 'already_reviewed');
        }
        if ($o->status !== 'submitted') {
            throw new DomainRuleViolation('The observation was corrected or voided after the suggestion; it no longer applies.', 'suggestion_outdated');
        }
        $user = $request->user();

        return DB::transaction(function () use ($c, $o, $decision, $valueId, $note, $user) {
            $newId = null;
            $edited = false;
            if ($decision === 'accept') {
                $chosen = $valueId ?? $c->value_id;
                if (! ClassificationValue::query()->whereKey($chosen)->where('scheme_id', $c->scheme_id)->exists()) {
                    throw new DomainRuleViolation('Choose a value from the same classification scheme.', 'invalid_value');
                }
                $edited = $chosen !== $c->value_id;
                $keep = $o->classifications()->where('source', 'human')->where('scheme_id', '!=', $c->scheme_id)->get(['scheme_id', 'value_id'])
                    ->map(fn ($x) => ['scheme_id' => $x->scheme_id, 'value_id' => $x->value_id])->all();
                $new = $this->revise->correct($o, $user, ['classifications' => [...$keep, ['scheme_id' => $c->scheme_id, 'value_id' => $chosen]]],
                    ($edited ? 'AI suggestion changed by reviewer' : 'AI suggestion accepted').($c->reason ? ': '.$c->reason : '.'));
                $newId = $new->id;
            }
            $c->forceFill(['review_status' => $decision === 'accept' ? 'accepted' : 'rejected', 'reviewed_by' => $user->id, 'reviewed_at' => now()])->save();
            $this->recorder->record($c->ai_interaction_id, $c->id, $decision === 'reject' ? 'rejected' : ($edited ? 'edited' : 'accepted'), $user, $note);

            return ['id' => $c->id, 'review_status' => $c->review_status, 'observation_id' => $newId ?? $o->id, 'corrected' => $newId !== null];
        });
    }

    private function authorizeReview(Request $request, Study $study): void
    {
        abort_unless(Gate::check('view', $study) && $request->user()->hasPermission('ai.review', $study->organization_id)
            && (Gate::check('review', $study) || Gate::check('update', $study) || Gate::check('observe', $study)), 403);
    }

    private function study(string $id): Study
    {
        abort_unless(Str::isUuid($id), 404);

        return Study::query()->findOrFail($id);
    }
}
