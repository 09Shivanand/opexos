<?php

namespace App\Modules\Improvement\Http\Controllers;

use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Configuration\Models\ClassificationScheme;
use App\Modules\Engagement\Models\Study;
use App\Modules\Identity\Models\User;
use App\Modules\Improvement\Http\Resources\FindingResource;
use App\Modules\Improvement\Models\Finding;
use App\Modules\Improvement\Models\FindingEvidence;
use App\Modules\Improvement\Models\Recommendation;
use App\Modules\Improvement\Services\EvidenceSnapshot;
use App\Modules\Notifications\Services\Notifier;
use App\Support\Exceptions\DomainRuleViolation;
use App\Support\Http\ApiResponse;
use App\Support\Http\ListQuery;
use App\Support\Tenancy\TenantRule;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class FindingController
{
    public function __construct(private readonly EvidenceSnapshot $snapshots, private readonly AuditLogger $audit, private readonly Notifier $notifier) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Finding::class);
        $request->validate(['filter' => ['sometimes', 'array'], 'q' => ['sometimes', 'string', 'max:200']]);

        $query = Finding::query()->visibleToUser($request->user())->with(['study', 'category', 'severity', 'owner', 'author'])->withCount('evidence');
        foreach (['study_id', 'project_id', 'organization_id', 'status', 'severity_value_id', 'category_value_id', 'origin', 'owner_id'] as $f) {
            if (filled($v = $request->input("filter.{$f}"))) {
                $query->whereIn($f, explode(',', (string) $v));
            }
        }
        if (filled($q = $request->input('q'))) {
            $query->whereRaw("search @@ plainto_tsquery('simple', ?)", [$q]);
        }
        ListQuery::sort($query, $request, ['created_at' => 'created_at', 'title' => 'title', 'status' => 'status', 'updated_at' => 'updated_at'], '-created_at');

        return ApiResponse::paginated(ListQuery::paginate($query, $request, 25), FindingResource::class);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $finding = $this->find($id);
        Gate::authorize('view', $finding);

        return ApiResponse::ok(new FindingResource($this->load($finding, $request->user())));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'study_id' => ['required', 'uuid', TenantRule::exists('studies')],
            ...$this->rules(true),
            'evidence' => ['sometimes', 'array', 'max:20'],
            'evidence.*.type' => ['required', Rule::in(FindingEvidence::TYPES)],
            'evidence.*.reference_id' => ['nullable', 'uuid'],
            'evidence.*.metric_key' => ['nullable', 'string', 'max:200'],
            'evidence.*.note' => ['nullable', 'string', 'max:1000'],
        ]);
        $study = Study::query()->findOrFail($data['study_id']);
        Gate::authorize('create', [Finding::class, $study]);
        $this->assertOwner($data['owner_id'] ?? null, $study->organization_id);

        $finding = DB::transaction(function () use ($data, $study, $request) {
            $finding = Finding::create([
                ...collect($data)->except(['evidence', 'study_id'])->all(),
                'study_id' => $study->id,
                'project_id' => $study->project_id,
                'organization_id' => $study->organization_id,
                'origin' => 'human',
                'created_by' => $request->user()->id,
            ]);
            foreach ($data['evidence'] ?? [] as $e) {
                $this->linkEvidence($finding, $e, $request->user());
            }

            return $finding;
        });

        return ApiResponse::created(new FindingResource($this->load($finding, $request->user())), 'Finding created.');
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $finding = $this->find($id);
        Gate::authorize('update', $finding);
        $data = $request->validate($this->rules(false));
        $this->assertOwner($data['owner_id'] ?? null, $finding->organization_id);
        $finding->fill($data)->save();

        return ApiResponse::ok(new FindingResource($this->load($finding, $request->user())), 'Finding saved.');
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $finding = $this->find($id);
        Gate::authorize('delete', $finding);
        $this->recordAiDecision($finding, $request->user(), false);
        $finding->delete();

        return ApiResponse::noContent('Draft finding deleted.');
    }

    public function addEvidence(Request $request, string $id): JsonResponse
    {
        $finding = $this->find($id);
        Gate::authorize('update', $finding);
        $data = $request->validate([
            'type' => ['required', Rule::in(FindingEvidence::TYPES)],
            'reference_id' => ['nullable', 'uuid', 'required_unless:type,metric'],
            'metric_key' => ['nullable', 'string', 'max:200', 'required_if:type,metric'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);
        $e = $this->linkEvidence($finding, $data, $request->user());

        return ApiResponse::created(['id' => $e->id, 'type' => $e->type, 'reference_id' => $e->reference_id, 'metric_key' => $e->metric_key, 'snapshot' => $e->snapshot, 'note' => $e->note], 'Evidence linked.');
    }

    public function removeEvidence(Request $request, string $evidence): JsonResponse
    {
        abort_unless(Str::isUuid($evidence), 404);
        $e = FindingEvidence::query()->findOrFail($evidence);
        $finding = Finding::query()->findOrFail($e->finding_id);
        Gate::authorize('update', $finding);
        $e->delete();
        $this->audit->record('finding.evidence_removed', $finding, ['type' => $e->type, 'reference_id' => $e->reference_id, 'metric_key' => $e->metric_key]);

        return ApiResponse::noContent('Evidence removed.');
    }

    public function submit(Request $request, string $id): JsonResponse
    {
        $finding = $this->find($id);
        Gate::authorize('submit', $finding);
        if (! $finding->evidence()->exists()) {
            throw new DomainRuleViolation('Link at least one piece of evidence (an observation, a metric, a KPI value or an attachment) before submitting for review.', 'evidence_required');
        }
        $finding->forceFill(['status' => 'in_review', 'submitted_at' => now(), 'review_note' => null])->save();
        $this->recordAiDecision($finding, $request->user(), true);

        // Tell the people who can approve it (never the author).
        $reviewers = User::query()->where('status', 'active')->where('id', '!=', $finding->created_by)->get()
            ->filter(fn (User $u) => $u->hasPermission('findings.approve', $finding->organization_id))->take(20);
        foreach ($reviewers as $u) {
            $this->notifier->notify($u, 'finding.review_requested', "Finding to review: {$finding->title}", null, "/findings/{$finding->id}", false);
        }

        return ApiResponse::ok(new FindingResource($this->load($finding, $request->user())), 'Submitted for review.');
    }

    public function review(Request $request, string $id): JsonResponse
    {
        $finding = $this->find($id);
        if ($finding->status === 'in_review' && $finding->created_by === $request->user()->id) {
            throw new DomainRuleViolation('You wrote this finding, so someone else must review it.', 'author_cannot_approve');
        }
        Gate::authorize('review', $finding);
        $data = $request->validate([
            'decision' => ['required', 'in:approve,reject'],
            'note' => ['nullable', 'string', 'max:2000', 'required_if:decision,reject'],
        ]);
        $finding->forceFill([
            'status' => $data['decision'] === 'approve' ? 'approved' : 'rejected',
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
            'review_note' => $data['note'] ?? null,
        ])->save();
        if ($finding->created_by && ($author = User::query()->find($finding->created_by))) {
            $verb = $data['decision'] === 'approve' ? 'approved' : 'returned';
            $this->notifier->notify($author, 'finding.reviewed', "Finding {$verb}: {$finding->title}", $data['note'] ?? null, "/findings/{$finding->id}", false);
        }

        return ApiResponse::ok(new FindingResource($this->load($finding, $request->user())), $data['decision'] === 'approve' ? 'Finding approved.' : 'Finding returned to the author.');
    }

    public function close(Request $request, string $id): JsonResponse
    {
        $finding = $this->find($id);
        Gate::authorize('close', $finding);
        $finding->forceFill(['status' => 'closed'])->save();

        return ApiResponse::ok(new FindingResource($this->load($finding, $request->user())), 'Finding closed.');
    }

    // ---------------------------------------------------------------------------------------

    /** @param array<string, mixed> $e */
    private function linkEvidence(Finding $finding, array $e, User $actor): FindingEvidence
    {
        $type = $e['type'];
        if ($type !== 'metric' && empty($e['reference_id'])) {
            throw new DomainRuleViolation('This evidence needs the id of what it refers to.', 'evidence_reference_required');
        }
        if ($type === 'metric' && empty($e['metric_key'])) {
            throw new DomainRuleViolation('Metric evidence needs a metric key.', 'evidence_reference_required');
        }
        $snapshot = $this->snapshots->make($finding, $type, $e['reference_id'] ?? null, $e['metric_key'] ?? null);
        $evidence = FindingEvidence::create([
            'finding_id' => $finding->id,
            'type' => $type,
            'reference_id' => $type === 'metric' ? null : $e['reference_id'],
            'metric_key' => $type === 'metric' ? $e['metric_key'] : null,
            'snapshot' => $snapshot,
            'note' => $e['note'] ?? null,
            'created_by' => $actor->id,
        ]);
        if ($type === 'pattern') {
            DB::table('study_patterns')->where('id', $e['reference_id'])->where('status', 'open')->update(['status' => 'converted', 'finding_id' => $finding->id, 'updated_at' => now()]);
        }
        $this->audit->record('finding.evidence_linked', $finding, null, ['type' => $type, 'reference_id' => $evidence->reference_id, 'metric_key' => $evidence->metric_key]);

        return $evidence;
    }

    /** @return array<string, mixed> */
    private function rules(bool $creating): array
    {
        $req = $creating ? 'required' : 'sometimes';

        return [
            'title' => [$req, 'string', 'max:255'],
            'description' => [$req, 'string', 'max:10000'],
            'category_value_id' => ['sometimes', 'nullable', 'uuid', self::inScheme(ClassificationScheme::FINDING_CATEGORY)],
            'severity_value_id' => ['sometimes', 'nullable', 'uuid', self::inScheme(ClassificationScheme::SEVERITY)],
            'root_cause' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'kpi_impact' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'kpi_definition_id' => ['sometimes', 'nullable', 'uuid', TenantRule::exists('kpi_definitions')],
            'owner_id' => ['sometimes', 'nullable', 'uuid'],
            'confidence' => ['sometimes', 'nullable', 'in:low,medium,high'],
            'root_cause_status' => ['sometimes', 'in:not_started,hypothesis,investigating,confirmed'],
        ];
    }

    public static function inScheme(string $code): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($code) {
            if ($value === null) {
                return;
            }
            $ok = DB::table('classification_values as v')->join('classification_schemes as s', 's.id', '=', 'v.scheme_id')
                ->where('v.id', $value)->where('s.code', $code)->where('v.active', true)->exists();
            if (! $ok) {
                $fail('Choose a value from the configured list.');
            }
        };
    }

    /** Submitting an AI draft accepts it (edited if the text changed); deleting it rejects it. */
    private function recordAiDecision(Finding $finding, User $user, bool $kept): void
    {
        if ($finding->origin !== 'ai' || ! $finding->ai_interaction_id) {
            return;
        }
        $drafts = \App\Modules\Intelligence\Models\AiInteraction::query()->find($finding->ai_interaction_id)?->output['result']['findings'] ?? [];
        $unchanged = collect($drafts)->contains(fn ($d) => ($d['title'] ?? null) === $finding->title && ($d['description'] ?? null) === $finding->description);
        app(\App\Modules\Intelligence\Services\AiReviewRecorder::class)->record($finding->ai_interaction_id, $finding->id, ! $kept ? 'rejected' : ($unchanged ? 'accepted' : 'edited'), $user);
    }

    private function assertOwner(?string $userId, string $organizationId): void
    {
        if ($userId === null) {
            return;
        }
        $u = User::query()->find($userId);
        if (! $u || ! $u->isActive() || ! $u->hasPermission('findings.view', $organizationId)) {
            throw new DomainRuleViolation('The owner must be an active user who can see findings for this customer.', 'invalid_owner');
        }
    }

    private function load(Finding $finding, User $user): Finding
    {
        return $finding->fresh()->load([
            'study', 'category', 'severity', 'kpi', 'owner', 'author', 'reviewer', 'evidence', 'opportunities',
            'recommendations' => fn ($q) => $q->visibleToUser($user)->withCount('actions')->with('owner'),
        ]);
    }

    private function find(string $id): Finding
    {
        abort_unless(Str::isUuid($id), 404);

        return Finding::query()->findOrFail($id);
    }
}
