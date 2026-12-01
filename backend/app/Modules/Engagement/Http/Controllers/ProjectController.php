<?php

namespace App\Modules\Engagement\Http\Controllers;

use App\Modules\Audit\Http\Resources\AuditLogResource;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Engagement\Actions\SyncMembers;
use App\Modules\Engagement\Actions\TransitionProject;
use App\Modules\Engagement\Http\Resources\ProjectResource;
use App\Modules\Engagement\Models\Project;
use App\Modules\Engagement\Models\ProjectMember;
use App\Modules\Engagement\Models\ProjectMilestone;
use App\Modules\Operations\Http\Controllers\EquipmentController;
use App\Support\Exceptions\DomainRuleViolation;
use App\Support\Http\ApiResponse;
use App\Support\Http\ListQuery;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantRule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class ProjectController
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Project::class);
        $request->validate(['filter.status' => ['nullable', Rule::in(Project::STATUSES)], 'filter.organization_id' => ['nullable', 'uuid'], 'filter.manager_id' => ['nullable', 'uuid']]);

        $query = Project::query()->with(['organization', 'manager'])->visibleTo($request->user(), 'projects.view')
            ->withCount(['studies', 'studies as active_studies_count' => fn ($q) => $q->where('status', 'in_progress')])
            ->when($request->input('filter.status'), fn ($q, $v) => $q->where('status', $v))
            ->when($request->input('filter.organization_id'), fn ($q, $v) => $q->where('organization_id', $v))
            ->when($request->input('filter.manager_id'), fn ($q, $v) => $q->where('manager_id', $v))
            ->when($request->boolean('mine'), fn ($q) => $q->where(fn ($w) => $w->where('manager_id', $request->user()->id)
                ->orWhereIn('id', ProjectMember::query()->where('user_id', $request->user()->id)->select('project_id'))));
        ListQuery::search($query, $request, ['name', 'code']);
        ListQuery::sort($query, $request, ['name' => 'name', 'code' => 'code', 'starts_on' => 'starts_on', 'ends_on' => 'ends_on', 'created_at' => 'created_at'], '-created_at');

        return ApiResponse::paginated(ListQuery::paginate($query, $request), ProjectResource::class);
    }

    public function store(Request $request, SyncMembers $members): JsonResponse
    {
        $data = $this->validated($request, null);
        Gate::authorize('create', [Project::class, $data['organization_id']]);

        $project = DB::transaction(function () use ($data, $request, $members) {
            $project = Project::create($data);
            $manager = $data['manager_id'] ?? $request->user()->id;
            $project->forceFill(['manager_id' => $manager])->save();
            $members->project($project, [['user_id' => $manager, 'role' => 'manager']]);

            return $project;
        });

        return ApiResponse::created(new ProjectResource($this->load($project)), 'Project created.');
    }

    public function show(Request $request, string $project): JsonResponse
    {
        $model = $this->find($project);
        Gate::authorize('view', $model);

        return ApiResponse::ok(new ProjectResource($this->load($model)));
    }

    public function update(Request $request, string $project, SyncMembers $members): JsonResponse
    {
        $model = $this->find($project);
        Gate::authorize('update', $model);
        $data = $this->validated($request, $model);

        DB::transaction(function () use ($model, $data, $members) {
            $model->fill($data)->save();
            if (array_key_exists('manager_id', $data) && $data['manager_id'] && ! $model->members()->where('user_id', $data['manager_id'])->exists()) {
                $current = $model->members()->get(['user_id', 'role'])->map(fn ($m) => ['user_id' => $m->user_id, 'role' => $m->role])->all();
                $members->project($model, [...$current, ['user_id' => $data['manager_id'], 'role' => 'manager']]);
            }
        });

        return ApiResponse::ok(new ProjectResource($this->load($model)), 'Project saved.');
    }

    public function destroy(string $project): JsonResponse
    {
        $model = $this->find($project);
        Gate::authorize('delete', $model);
        if ($model->status !== 'draft' || $model->studies()->exists()) {
            throw new DomainRuleViolation('Only draft projects without studies can be deleted. Cancel the project instead.', 'project_in_use');
        }
        $model->delete();

        return ApiResponse::noContent('Project deleted.');
    }

    public function transition(Request $request, string $project, TransitionProject $transition): JsonResponse
    {
        $model = $this->find($project);
        Gate::authorize('update', $model);
        $data = $request->validate(['status' => ['required', Rule::in(Project::STATUSES)]]);

        return ApiResponse::ok(new ProjectResource($this->load($transition->handle($model, $data['status']))), 'Project status changed.');
    }

    public function members(Request $request, string $project, SyncMembers $members): JsonResponse
    {
        $model = $this->find($project);
        Gate::authorize('update', $model);
        $data = $request->validate([
            'members' => ['present', 'array', 'max:100'],
            'members.*.user_id' => ['required', 'uuid', 'distinct', TenantRule::exists('users')],
            'members.*.role' => ['required', Rule::in(ProjectMember::ROLES)],
        ]);
        if ($model->manager_id && ! collect($data['members'])->contains('user_id', $model->manager_id)) {
            throw new DomainRuleViolation('The project manager must stay on the team.', 'manager_required');
        }
        $members->project($model, $data['members']);

        return ApiResponse::ok(new ProjectResource($this->load($model)), 'Team updated.');
    }

    public function storeMilestone(Request $request, string $project): JsonResponse
    {
        $model = $this->find($project);
        Gate::authorize('update', $model);
        $data = $request->validate(['name' => ['required', 'string', 'max:200'], 'due_on' => ['required', 'date']]);
        ProjectMilestone::create([...$data, 'project_id' => $model->id, 'sort_order' => $model->milestones()->count()]);

        return ApiResponse::created(new ProjectResource($this->load($model)), 'Milestone added.');
    }

    public function updateMilestone(Request $request, string $project, string $milestone): JsonResponse
    {
        $model = $this->find($project);
        Gate::authorize('update', $model);
        $m = ProjectMilestone::query()->where('project_id', $model->id)->findOrFail($milestone);
        $data = $request->validate(['name' => ['sometimes', 'string', 'max:200'], 'due_on' => ['sometimes', 'date'], 'completed' => ['sometimes', 'boolean']]);
        if (array_key_exists('completed', $data)) {
            $data['completed_at'] = $data['completed'] ? ($m->completed_at ?? now()) : null;
            unset($data['completed']);
        }
        $m->update($data);

        return ApiResponse::ok(new ProjectResource($this->load($model)), 'Milestone saved.');
    }

    public function destroyMilestone(string $project, string $milestone): JsonResponse
    {
        $model = $this->find($project);
        Gate::authorize('update', $model);
        ProjectMilestone::query()->where('project_id', $model->id)->findOrFail($milestone)->delete();

        return ApiResponse::ok(new ProjectResource($this->load($model)), 'Milestone removed.');
    }

    /** The project's audit trail (project, its studies, team and milestones). */
    public function activity(Request $request, string $project): JsonResponse
    {
        $model = $this->find($project);
        Gate::authorize('view', $model);
        $ids = [$model->id, ...$model->studies()->pluck('id')->all(), ...$model->milestones()->pluck('id')->all(), ...$model->members()->pluck('id')->all()];
        $logs = AuditLog::query()->whereIn('subject_id', $ids)->orderByDesc('created_at')->limit(100)->get();

        return ApiResponse::ok(AuditLogResource::collection($logs)->resolve($request));
    }

    private function find(string $id): Project
    {
        abort_unless(Str::isUuid($id), 404);

        return Project::query()->findOrFail($id);
    }

    private function load(Project $project): Project
    {
        return $project->fresh(['organization', 'manager', 'primaryOrgUnit', 'members.user', 'milestones'])->loadCount('studies');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Project $existing): array
    {
        $org = $existing?->organization_id ?? $request->input('organization_id');
        $req = $existing ? 'sometimes' : 'required';

        $data = $request->validate([
            'organization_id' => $existing ? ['prohibited'] : ['required', 'uuid', TenantRule::exists('organizations')],
            'code' => [$req, 'string', 'max:40', 'regex:/^[A-Za-z0-9][A-Za-z0-9._-]*$/', EquipmentController::uniqueIn('projects', 'code', $org, $existing)],
            'name' => [$req, 'string', 'max:200'],
            'objective' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'scope' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'primary_org_unit_id' => ['sometimes', 'nullable', 'uuid', TenantRule::inOrganization('org_units', $org)],
            'manager_id' => ['sometimes', 'nullable', 'uuid', TenantRule::exists('users')],
            'starts_on' => ['sometimes', 'nullable', 'date'],
            'ends_on' => ['sometimes', 'nullable', 'date', 'after_or_equal:starts_on'],
            'budget_amount' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:9999999999999999'],
            'budget_currency' => ['sometimes', 'nullable', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
        ]);
        if (array_key_exists('budget_amount', $data) && $data['budget_amount'] !== null && empty($data['budget_currency'])) {
            $data['budget_currency'] = $existing?->budget_currency ?? app(TenantContext::class)->tenant()->currency;
        }

        return $data;
    }
}
