<?php

namespace App\Modules\Improvement\Http\Controllers;

use App\Modules\Identity\Models\User;
use App\Modules\Improvement\Http\Resources\RecommendationResource;
use App\Modules\Improvement\Models\Finding;
use App\Modules\Improvement\Models\Recommendation;
use App\Modules\Notifications\Services\Notifier;
use App\Support\Exceptions\DomainRuleViolation;
use App\Support\Http\ApiResponse;
use App\Support\Http\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

final class RecommendationController
{
    public function __construct(private readonly Notifier $notifier) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Recommendation::class);
        $query = Recommendation::query()->visibleToUser($request->user())->with(['finding', 'owner'])->withCount('actions');
        foreach (['finding_id', 'organization_id', 'status', 'origin', 'owner_id', 'priority', 'effort'] as $f) {
            if (filled($v = $request->input("filter.{$f}"))) {
                $query->whereIn($f, explode(',', (string) $v));
            }
        }
        if (filled($p = $request->input('filter.project_id'))) {
            $query->whereIn('finding_id', Finding::query()->where('project_id', $p)->select('id'));
        }
        if (filled($s = $request->input('filter.study_id'))) {
            $query->whereIn('finding_id', Finding::query()->where('study_id', $s)->select('id'));
        }
        ListQuery::search($query, $request, ['title', 'rationale']);
        ListQuery::sort($query, $request, ['priority' => 'priority', 'created_at' => 'created_at', 'title' => 'title', 'status' => 'status'], 'priority');

        return ApiResponse::paginated(ListQuery::paginate($query, $request, 25), RecommendationResource::class);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $rec = $this->find($id);
        Gate::authorize('view', $rec);

        return ApiResponse::ok(new RecommendationResource($rec->load(['finding', 'owner', 'actions.owner', 'actions.benefits'])));
    }

    public function store(Request $request, string $finding): JsonResponse
    {
        abort_unless(Str::isUuid($finding), 404);
        $f = Finding::query()->findOrFail($finding);
        if ($f->status !== 'approved') {
            throw new DomainRuleViolation('Recommendations are made on approved findings.', 'finding_not_approved');
        }
        Gate::authorize('create', [Recommendation::class, $f]);
        $data = $request->validate($this->rules(true));
        $this->assertOwner($data['owner_id'] ?? null, $f->organization_id);

        // A person writing a recommendation has, by definition, accepted it; it now needs approval.
        $rec = Recommendation::create([...$data, 'finding_id' => $f->id, 'organization_id' => $f->organization_id, 'status' => 'accepted', 'origin' => 'human', 'created_by' => $request->user()->id]);
        $this->notifyApprovers($rec);

        return ApiResponse::created(new RecommendationResource($rec->fresh(['finding', 'owner'])), 'Recommendation added. It now needs approval.');
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $rec = $this->find($id);
        Gate::authorize('update', $rec);
        $data = $request->validate($this->rules(false));
        $this->assertOwner($data['owner_id'] ?? null, $rec->organization_id);
        $rec->fill($data)->save();

        return ApiResponse::ok(new RecommendationResource($rec->fresh(['finding', 'owner'])), 'Recommendation saved.');
    }

    /** A person accepts or rejects an AI proposal. Accepting makes them responsible for it. */
    public function review(Request $request, string $id): JsonResponse
    {
        $rec = $this->find($id);
        Gate::authorize('review', $rec);
        $data = $request->validate([
            'decision' => ['required', 'in:accept,reject'],
            'note' => ['nullable', 'string', 'max:2000', 'required_if:decision,reject'],
            // "Edit & accept": the reviewer may correct the suggestion while accepting it.
            'edits' => ['sometimes', 'array:title,rationale,expected_impact,effort,priority', 'prohibited_if:decision,reject'],
            'edits.title' => ['sometimes', 'string', 'max:255'],
            'edits.rationale' => ['sometimes', 'string', 'max:10000'],
            'edits.expected_impact' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'edits.effort' => ['sometimes', 'nullable', 'in:S,M,L'],
            'edits.priority' => ['sometimes', 'integer', 'between:1,4'],
        ]);
        $edited = false;
        if (! empty($data['edits'])) {
            $rec->fill($data['edits']);
            $edited = $rec->isDirty();
        }
        $rec->forceFill([
            'status' => $data['decision'] === 'accept' ? 'accepted' : 'rejected',
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
            'review_note' => $data['note'] ?? null,
        ])->save();
        if ($rec->origin === 'ai') {
            app(\App\Modules\Intelligence\Services\AiReviewRecorder::class)->record($rec->ai_interaction_id, $rec->id, $data['decision'] === 'reject' ? 'rejected' : ($edited ? 'edited' : 'accepted'), $request->user(), $data['note'] ?? null);
        }
        if ($data['decision'] === 'accept') {
            $this->notifyApprovers($rec);
        }

        return ApiResponse::ok(new RecommendationResource($rec->fresh(['finding', 'owner'])), $data['decision'] === 'accept' ? 'Suggestion accepted. It now needs approval.' : 'Suggestion rejected.');
    }

    public function approve(Request $request, string $id): JsonResponse
    {
        $rec = $this->find($id);
        if ($rec->status === 'accepted' && in_array($request->user()->id, [$rec->created_by, $rec->reviewed_by], true)) {
            throw new DomainRuleViolation('You wrote or accepted this recommendation, so someone else must approve it.', 'author_cannot_approve');
        }
        Gate::authorize('approve', $rec);
        $data = $request->validate(['decision' => ['required', 'in:approve,reject'], 'note' => ['nullable', 'string', 'max:2000', 'required_if:decision,reject']]);
        $approve = $data['decision'] === 'approve';
        $rec->forceFill([
            'status' => $approve ? 'approved' : 'rejected',
            'approved_by' => $approve ? $request->user()->id : null,
            'approved_at' => $approve ? now() : null,
            'review_note' => $data['note'] ?? $rec->review_note,
        ])->save();
        foreach (array_unique(array_filter([$rec->created_by, $rec->reviewed_by, $rec->owner_id])) as $uid) {
            if ($u = User::query()->find($uid)) {
                $this->notifier->notify($u, 'recommendation.decided', ($approve ? 'Recommendation approved: ' : 'Recommendation rejected: ').$rec->title, $data['note'] ?? null, "/recommendations/{$rec->id}", false);
            }
        }

        return ApiResponse::ok(new RecommendationResource($rec->fresh(['finding', 'owner'])), $approve ? 'Recommendation approved.' : 'Recommendation rejected.');
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $rec = $this->find($id);
        Gate::authorize('delete', $rec);
        $rec->delete();

        return ApiResponse::noContent('Recommendation deleted.');
    }

    private function notifyApprovers(Recommendation $rec): void
    {
        User::query()->where('status', 'active')->whereNotIn('id', array_filter([$rec->created_by, $rec->reviewed_by]))->get()
            ->filter(fn (User $u) => $u->hasPermission('recommendations.approve', $rec->organization_id))->take(20)
            ->each(fn (User $u) => $this->notifier->notify($u, 'recommendation.approval_requested', "Recommendation to approve: {$rec->title}", null, "/recommendations/{$rec->id}", false));
    }

    /** @return array<string, mixed> */
    private function rules(bool $creating): array
    {
        $req = $creating ? 'required' : 'sometimes';

        return [
            'title' => [$req, 'string', 'max:255'],
            'rationale' => [$req, 'string', 'max:10000'],
            'expected_impact' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'impact_value' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:9999999999999999'],
            'impact_unit' => ['sometimes', 'nullable', 'string', 'max:30'],
            'impact_currency' => ['sometimes', 'nullable', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
            'effort' => ['sometimes', 'nullable', 'in:S,M,L'],
            'priority' => ['sometimes', 'integer', 'between:1,4'],
            'risk' => ['sometimes', 'nullable', 'in:low,medium,high'],
            'category_value_id' => ['sometimes', 'nullable', 'uuid', FindingController::inScheme('recommendation_category')],
            'owner_id' => ['sometimes', 'nullable', 'uuid'],
            'assumptions' => ['sometimes', 'array', 'max:20'],
            'assumptions.*' => ['string', 'max:500'],
        ];
    }

    private function assertOwner(?string $userId, string $organizationId): void
    {
        if ($userId === null) {
            return;
        }
        $u = User::query()->find($userId);
        if (! $u || ! $u->isActive() || ! $u->hasPermission('recommendations.view', $organizationId)) {
            throw new DomainRuleViolation('The owner must be an active user who can see recommendations for this customer.', 'invalid_owner');
        }
    }

    private function find(string $id): Recommendation
    {
        abort_unless(Str::isUuid($id), 404);

        return Recommendation::query()->findOrFail($id);
    }
}
