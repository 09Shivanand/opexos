<?php

namespace App\Modules\Improvement\Http\Controllers;

use App\Modules\Identity\Models\User;
use App\Modules\Improvement\Http\Resources\ActionResource;
use App\Modules\Files\Services\TenantStorage;
use App\Modules\Improvement\Models\Action;
use App\Modules\Improvement\Models\ActionComment;
use App\Modules\Improvement\Models\Finding;
use App\Modules\Improvement\Models\Recommendation;
use App\Modules\Notifications\Services\Notifier;
use App\Support\Exceptions\DomainRuleViolation;
use App\Support\Http\ApiResponse;
use App\Support\Http\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class ActionController
{
    public function __construct(private readonly Notifier $notifier) {}

    /** List, and the action board (?view=board groups by status). */
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Action::class);
        $user = $request->user();
        $query = Action::query()->visibleToUser($user)->with(['owner', 'recommendation.finding']);

        if ($request->boolean('mine') || ! $user->hasPermission('actions.view')) {
            $query->where('owner_id', $user->id);
        }
        foreach (['status', 'owner_id', 'organization_id', 'recommendation_id', 'priority'] as $f) {
            if (filled($v = $request->input("filter.{$f}"))) {
                $query->whereIn($f, explode(',', (string) $v));
            }
        }
        if (filled($p = $request->input('filter.project_id'))) {
            $query->whereIn('recommendation_id', Recommendation::query()->whereIn('finding_id', Finding::query()->where('project_id', $p)->select('id'))->select('id'));
        }
        if ($request->boolean('overdue')) {
            $query->overdue();
        }
        if (filled($d = $request->input('filter.due_before'))) {
            $query->where('due_on', '<=', $d);
        }
        ListQuery::search($query, $request, ['title', 'description', 'owner_name']);

        if ($request->query('view') === 'board') {
            $items = $query->orderByRaw('due_on asc nulls last')->limit(500)->get();
            $columns = [];
            foreach (Action::STATUSES as $status) {
                $col = $items->where('status', $status)->values();
                $columns[] = ['status' => $status, 'count' => $col->count(), 'overdue' => $col->filter->isOverdue()->count(), 'items' => ActionResource::collection($col)->resolve($request)];
            }

            return ApiResponse::ok($columns, null, ['total' => $items->count(), 'overdue' => $items->filter->isOverdue()->count()]);
        }

        ListQuery::sort($query, $request, ['due_on' => 'due_on', 'created_at' => 'created_at', 'status' => 'status', 'title' => 'title'], 'due_on');

        return ApiResponse::paginated(ListQuery::paginate($query, $request, 25), ActionResource::class);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $action = $this->find($id);
        Gate::authorize('view', $action);

        return ApiResponse::ok(new ActionResource($action->load(['owner', 'verifier', 'recommendation.finding', 'benefits.kpi', 'benefits.evidenceFile', 'benefits.verifier'])));
    }

    public function store(Request $request, string $recommendation): JsonResponse
    {
        abort_unless(Str::isUuid($recommendation), 404);
        $rec = Recommendation::query()->findOrFail($recommendation);
        if ($rec->status !== 'approved') {
            throw new DomainRuleViolation('Actions are created from approved recommendations.', 'recommendation_not_approved');
        }
        Gate::authorize('create', [Action::class, $rec]);
        $data = $request->validate($this->rules(true));
        $this->assertOwner($data, $rec->organization_id);

        $action = Action::create([...$data, 'recommendation_id' => $rec->id, 'organization_id' => $rec->organization_id, 'created_by' => $request->user()->id]);
        $this->notifyOwner($action, $request->user());

        return ApiResponse::created(new ActionResource($action->fresh(['owner', 'recommendation'])), 'Action created.');
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $action = $this->find($id);
        Gate::authorize('update', $action);
        $data = $request->validate($this->rules(false));
        if (array_key_exists('owner_id', $data) || array_key_exists('owner_name', $data)) {
            $merged = ['owner_id' => $data['owner_id'] ?? null, 'owner_name' => $data['owner_name'] ?? null];
            $this->assertOwner($merged, $action->organization_id);
            $data = [...$data, ...$merged];
        }
        $previousOwner = $action->owner_id;
        $action->fill($data)->save();
        if ($action->owner_id && $action->owner_id !== $previousOwner) {
            $this->notifyOwner($action, $request->user());
        }

        return ApiResponse::ok(new ActionResource($action->fresh(['owner', 'recommendation'])), 'Action saved.');
    }

    public function transition(Request $request, string $id): JsonResponse
    {
        $action = $this->find($id);
        Gate::authorize('transition', $action);
        $data = $request->validate([
            'status' => ['required', Rule::in(['open', 'assigned', 'in_progress', 'blocked', 'completed', 'cancelled'])],
            'note' => ['nullable', 'string', 'max:2000', 'required_if:status,blocked'],
        ]);
        $to = $data['status'];
        $user = $request->user();
        if (! in_array($to, Action::TRANSITIONS[$action->status] ?? [], true)) {
            throw new DomainRuleViolation("An action cannot move from “{$action->status}” to “{$to}”.", 'invalid_transition');
        }
        $manager = $user->hasPermission('actions.manage', $action->organization_id);
        if (! $manager && ! in_array($to, Action::OWNER_MOVES, true)) {
            throw new DomainRuleViolation('Only someone who manages actions can make this change.', 'cannot_cancel');
        }
        if ($to === 'assigned' && ! $action->owner_id && ! $action->owner_name) {
            throw new DomainRuleViolation('Give the action an owner before marking it assigned.', 'owner_required');
        }

        DB::transaction(function () use ($action, $to, $data, $user) {
            $from = $action->status;
            $action->forceFill([
                'status' => $to,
                'completed_at' => $to === 'completed' ? now() : (in_array($to, Action::ACTIVE, true) ? null : $action->completed_at),
                'blocked_reason' => $to === 'blocked' ? $data['note'] : null,
                'validation_note' => $to === 'completed' && ! empty($data['note']) ? $data['note'] : $action->validation_note,
            ])->save();
            ActionComment::record($action, $user, 'status', trim("Status {$from} → {$to}.".(! empty($data['note']) ? ' '.$data['note'] : '')));
            $this->syncRecommendation($action);
        });

        return ApiResponse::ok(new ActionResource($action->fresh(['owner', 'recommendation'])), 'Action updated.');
    }

    /** Validation checks the work was done and had the intended effect. */
    public function verify(Request $request, string $id): JsonResponse
    {
        $action = $this->find($id);
        Gate::authorize('verify', $action);
        $data = $request->validate(['validation_note' => ['required', 'string', 'min:5', 'max:5000']]);
        DB::transaction(function () use ($action, $data, $request) {
            $action->forceFill(['status' => 'validated', 'validation_note' => $data['validation_note'], 'verified_by' => $request->user()->id, 'verified_at' => now()])->save();
            ActionComment::record($action, $request->user(), 'status', 'Validated: '.$data['validation_note']);
            $this->syncRecommendation($action);
        });

        return ApiResponse::ok(new ActionResource($action->fresh(['owner', 'recommendation', 'verifier'])), 'Action validated.');
    }

    public function close(Request $request, string $id): JsonResponse
    {
        $action = $this->find($id);
        Gate::authorize('close', $action);
        DB::transaction(function () use ($action, $request) {
            $action->forceFill(['status' => 'closed', 'closed_at' => now()])->save();
            ActionComment::record($action, $request->user(), 'status', 'Closed.');
        });

        return ApiResponse::ok(new ActionResource($action->fresh(['owner', 'recommendation', 'verifier'])), 'Action closed.');
    }

    public function comments(Request $request, string $id): JsonResponse
    {
        $action = $this->find($id);
        Gate::authorize('view', $action);

        return ApiResponse::ok($action->comments()->with(['user:id,name', 'file'])->get()->map(fn (ActionComment $c) => [
            'id' => $c->id, 'kind' => $c->kind, 'body' => $c->body, 'user' => $c->user ? ['id' => $c->user->id, 'name' => $c->user->name] : null,
            'file' => $c->file ? ['id' => $c->file->id, 'name' => $c->file->original_name] : null, 'created_at' => $c->created_at->toIso8601String(),
        ])->values());
    }

    /** A comment, optionally with an evidence file (photo, document). Append-only. */
    public function addComment(Request $request, string $id, TenantStorage $storage): JsonResponse
    {
        $action = $this->find($id);
        Gate::authorize('comment', $action);
        $data = $request->validate(['body' => ['required', 'string', 'max:5000'], 'file' => ['sometimes', 'file', 'max:25600']]);
        $file = $request->hasFile('file') ? $storage->store($request->file('file'), 'document') : null;
        $c = ActionComment::record($action, $request->user(), $file ? 'evidence' : 'comment', $data['body'], $file?->id);

        return ApiResponse::created(['id' => $c->id, 'kind' => $c->kind, 'body' => $c->body, 'file' => $file ? ['id' => $file->id, 'name' => $file->original_name] : null, 'created_at' => $c->created_at->toIso8601String()], 'Comment added.');
    }

    public function commentFileUrl(Request $request, string $comment, TenantStorage $storage): JsonResponse
    {
        abort_unless(Str::isUuid($comment), 404);
        $c = ActionComment::query()->findOrFail($comment);
        Gate::authorize('view', $this->find($c->action_id));
        abort_unless($c->file_id !== null, 404);

        return ApiResponse::ok(['url' => $storage->temporaryUrl(\App\Modules\Files\Models\StoredFile::query()->findOrFail($c->file_id))]);
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $action = $this->find($id);
        Gate::authorize('delete', $action);
        $action->delete();

        return ApiResponse::noContent('Action deleted.');
    }

    /** When every remaining action is verified, the recommendation is implemented. */
    private function syncRecommendation(Action $action): void
    {
        $rec = Recommendation::query()->find($action->recommendation_id);
        if (! $rec || ! in_array($rec->status, ['approved', 'implemented'], true)) {
            return;
        }
        $statuses = Action::query()->where('recommendation_id', $rec->id)->where('status', '!=', 'cancelled')->pluck('status');
        $implemented = $statuses->isNotEmpty() && $statuses->every(fn ($s) => in_array($s, ['validated', 'closed'], true));
        $target = $implemented ? 'implemented' : 'approved';
        if ($rec->status !== $target) {
            $rec->forceFill(['status' => $target])->save();
        }
    }

    /** @return array<string, mixed> */
    private function rules(bool $creating): array
    {
        return [
            'title' => [$creating ? 'required' : 'sometimes', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'owner_id' => ['sometimes', 'nullable', 'uuid'],
            'owner_name' => ['sometimes', 'nullable', 'string', 'max:160'],
            'due_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'priority' => ['sometimes', 'integer', 'between:1,4'],
        ];
    }

    /** An owner is a workspace user, or a named customer person without an account. @param array<string, mixed> $data */
    private function assertOwner(array $data, string $organizationId): void
    {
        $id = $data['owner_id'] ?? null;
        $name = trim((string) ($data['owner_name'] ?? ''));
        if ($id === null && $name === '') {
            throw new DomainRuleViolation('Every action needs an owner: a user, or the name of the person responsible.', 'owner_required');
        }
        if ($id !== null) {
            $u = User::query()->find($id);
            if (! $u || ! $u->isActive() || ! ($u->hasPermission('actions.view', $organizationId) || $u->hasPermission('actions.update_own', $organizationId))) {
                throw new DomainRuleViolation('The owner must be an active user who can see actions for this customer.', 'invalid_owner');
            }
        }
    }

    private function notifyOwner(Action $action, User $actor): void
    {
        if ($action->owner_id && $action->owner_id !== $actor->id && ($owner = User::query()->find($action->owner_id))) {
            $due = $action->due_on ? ' Due '.$action->due_on->toFormattedDateString().'.' : '';
            $this->notifier->notify($owner, 'action.assigned', "Action assigned to you: {$action->title}", trim("{$actor->name} assigned this action to you.{$due}"), "/actions/{$action->id}");
        }
    }

    private function find(string $id): Action
    {
        abort_unless(Str::isUuid($id), 404);

        return Action::query()->findOrFail($id);
    }
}
