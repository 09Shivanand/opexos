<?php

namespace App\Modules\Engagement\Http\Controllers;

use App\Modules\Configuration\Models\ClassificationScheme;
use App\Modules\Configuration\Models\ClassificationValue;
use App\Modules\Configuration\Services\CustomFields;
use App\Modules\Engagement\Actions\SyncMembers;
use App\Modules\Engagement\Actions\TransitionStudy;
use App\Modules\Engagement\Http\Resources\StudyResource;
use App\Modules\Engagement\Models\Project;
use App\Modules\Engagement\Models\Study;
use App\Modules\Engagement\Models\StudyMember;
use App\Modules\Engagement\Support\StudySettings;
use App\Modules\Process\Models\ProcessNode;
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

final class StudyController
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Study::class);
        $request->validate([
            'filter.status' => ['nullable', Rule::in(Study::STATUSES)], 'filter.method' => ['nullable', Rule::in(Study::METHODS)],
            'filter.project_id' => ['nullable', 'uuid'], 'filter.organization_id' => ['nullable', 'uuid'], 'filter.org_unit_id' => ['nullable', 'uuid'],
        ]);

        $query = Study::query()->with(['project', 'orgUnit', 'studyType', 'members.user'])->withCount('validObservations')
            ->visibleToUser($request->user())
            ->when($request->input('filter.status'), fn ($q, $v) => $q->where('status', $v))
            ->when($request->input('filter.method'), fn ($q, $v) => $q->where('method', $v))
            ->when($request->input('filter.project_id'), fn ($q, $v) => $q->where('project_id', $v))
            ->when($request->input('filter.organization_id'), fn ($q, $v) => $q->where('organization_id', $v))
            ->when($request->input('filter.org_unit_id'), fn ($q, $v) => $q->where('org_unit_id', $v))
            ->when($request->boolean('mine'), fn ($q) => $q->whereIn('id', StudyMember::query()->where('user_id', $request->user()->id)->select('study_id')));
        ListQuery::search($query, $request, ['studies.name', 'studies.code']);
        ListQuery::sort($query, $request, ['name' => 'name', 'code' => 'code', 'starts_on' => 'starts_on', 'status' => 'status', 'created_at' => 'created_at'], '-created_at');

        return ApiResponse::paginated(ListQuery::paginate($query, $request), StudyResource::class);
    }

    public function store(Request $request, SyncMembers $members): JsonResponse
    {
        $project = Project::query()->findOrFail($request->validate(['project_id' => ['required', 'uuid', TenantRule::exists('projects')]])['project_id']);
        Gate::authorize('create', [Study::class, $project]);
        if (in_array($project->status, ['completed', 'cancelled'], true)) {
            throw new DomainRuleViolation('Studies cannot be added to a completed or cancelled project.', 'project_closed');
        }
        $data = $this->validated($request, $project, null);

        $study = DB::transaction(function () use ($data, $project, $request, $members) {
            $study = new Study([...collect($data)->except(['members', 'batch_ids'])->all(), 'project_id' => $project->id]);
            $study->settings = $this->withDefaultSchemes(StudySettings::validate($data['method'], $data['settings'] ?? []), $study);
            $study->save();

            $team = $data['members'] ?? [];
            if (! collect($team)->contains('user_id', $request->user()->id) && ! $request->user()->hasPermission('projects.manage', $project->organization_id)) {
                $team[] = ['user_id' => $request->user()->id, 'role' => 'lead'];
            }
            $members->study($study, $team);
            $study->batches()->sync(collect($data['batch_ids'] ?? [])->mapWithKeys(fn ($id) => [$id => ['tenant_id' => $study->tenant_id, 'id' => (string) Str::uuid7()]])->all());

            return $study;
        });

        return ApiResponse::created(new StudyResource($this->load($study)), 'Study created.');
    }

    public function show(string $study): JsonResponse
    {
        $model = $this->find($study);
        Gate::authorize('view', $model);

        return ApiResponse::ok(new StudyResource($this->load($model)));
    }

    public function update(Request $request, string $study): JsonResponse
    {
        $model = $this->find($study);
        Gate::authorize('update', $model);
        if (in_array($model->status, Study::CLOSED, true)) {
            throw new DomainRuleViolation('A completed, archived or cancelled study cannot be edited.', 'study_closed');
        }
        $data = $this->validated($request, $model->project, $model);

        if (isset($data['method']) && $data['method'] !== $model->method && $model->observations()->exists()) {
            throw new DomainRuleViolation('The method cannot change once observations exist.', 'method_locked');
        }
        if (array_key_exists('process_node_id', $data) && $data['process_node_id'] !== $model->process_node_id && $model->observations()->exists()) {
            throw new DomainRuleViolation('The process scope cannot change once observations exist.', 'scope_locked');
        }

        DB::transaction(function () use ($model, $data) {
            $settings = $data['settings'] ?? null;
            unset($data['settings'], $data['members'], $data['batch_ids']);
            $model->fill($data);
            if ($settings !== null || $model->isDirty('method')) {
                $model->settings = StudySettings::validate($model->method, $settings ?? [], $model->settings ?? []);
            }
            $model->save();
        });

        return ApiResponse::ok(new StudyResource($this->load($model)), 'Study saved.');
    }

    public function destroy(string $study): JsonResponse
    {
        $model = $this->find($study);
        Gate::authorize('delete', $model);
        if (! in_array($model->status, ['draft', 'planned'], true) || $model->observations()->exists()) {
            throw new DomainRuleViolation('Only draft or planned studies without observations can be deleted. Cancel it instead.', 'study_in_use');
        }
        $model->delete();

        return ApiResponse::noContent('Study deleted.');
    }

    public function transition(Request $request, string $study, TransitionStudy $transition): JsonResponse
    {
        $model = $this->find($study);
        Gate::authorize('view', $model);
        $data = $request->validate(['status' => ['required', Rule::in(Study::STATUSES)]]);

        return ApiResponse::ok(new StudyResource($this->load($transition->handle($model, $data['status'], $request->user()))), 'Study status changed.');
    }

    public function members(Request $request, string $study, SyncMembers $members): JsonResponse
    {
        $model = $this->find($study);
        Gate::authorize('update', $model);
        $data = $request->validate([
            'members' => ['present', 'array', 'max:50'],
            'members.*.user_id' => ['required', 'uuid', 'distinct', TenantRule::exists('users')],
            'members.*.role' => ['required', Rule::in(StudyMember::ROLES)],
        ]);
        $members->study($model, $data['members']);

        return ApiResponse::ok(new StudyResource($this->load($model)), 'Study team updated.');
    }

    public function batches(Request $request, string $study): JsonResponse
    {
        $model = $this->find($study);
        Gate::authorize('update', $model);
        $data = $request->validate(['batch_ids' => ['present', 'array', 'max:100'], 'batch_ids.*' => ['uuid', 'distinct', TenantRule::inOrganization('batches', $model->organization_id)]]);
        $model->batches()->sync(collect($data['batch_ids'])->mapWithKeys(fn ($id) => [$id => ['tenant_id' => $model->tenant_id, 'id' => (string) Str::uuid7()]])->all());

        return ApiResponse::ok(new StudyResource($this->load($model)), 'Planned batches updated.');
    }

    private function find(string $id): Study
    {
        abort_unless(Str::isUuid($id), 404);

        return Study::query()->findOrFail($id);
    }

    private function load(Study $study): Study
    {
        return $study->fresh(['project', 'orgUnit', 'processNode', 'studyType', 'members.user', 'batches'])->loadCount('validObservations');
    }

    /** Pre-select the classification schemes the capture screen offers. @param array<string, mixed> $settings */
    private function withDefaultSchemes(array $settings, Study $study): array
    {
        $template = $study->studyType?->template_key;
        foreach (['motion' => ClassificationScheme::MOTION, 'value_class' => ClassificationScheme::VALUE_CLASS, 'delay_reason' => ClassificationScheme::DELAY_REASON, 'observation_type' => ClassificationScheme::OBSERVATION_TYPE, 'sampling_category' => ClassificationScheme::SAMPLING_CATEGORY, 'equipment_state' => ClassificationScheme::EQUIPMENT_STATE] as $slot => $code) {
            if (empty($settings['schemes'][$slot])) {
                $scheme = ClassificationScheme::forCode($code, $template);
                if ($scheme) {
                    $settings['schemes'][$slot] = $scheme->id;
                }
            }
        }

        return $settings;
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, Project $project, ?Study $existing): array
    {
        $org = $project->organization_id;
        $req = $existing ? 'sometimes' : 'required';
        $fields = app(CustomFields::class);

        // Accept the methodology key or its registry code (TIME_STUDY ...); planned ones are refused clearly.
        if (is_string($request->input('method'))) {
            $m = \App\Modules\Methodology\MethodologyRegistry::find($request->input('method'));
            if ($m && ! $m->isLive()) {
                throw new DomainRuleViolation("{$m->name()} is on the roadmap but not available yet.", 'methodology_not_available');
            }
            if ($m) {
                $request->merge(['method' => $m->key]);
            }
        }

        $data = $request->validate([
            'project_id' => $existing ? ['prohibited'] : ['required'],
            'code' => [$req, 'string', 'max:40', 'regex:/^[A-Za-z0-9][A-Za-z0-9._-]*$/', $this->uniqueCode($project, $existing)],
            'name' => [$req, 'string', 'max:200'],
            'method' => [$req, Rule::in(\App\Modules\Methodology\MethodologyRegistry::liveKeys())],
            'study_type_value_id' => ['sometimes', 'nullable', 'uuid', $this->studyTypeRule()],
            'org_unit_id' => [$req, 'uuid', TenantRule::inOrganization('org_units', $org)],
            'process_node_id' => ['sometimes', 'nullable', 'uuid', TenantRule::inOrganization('process_nodes', $org)],
            'objective' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'scope' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'methodology' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'planned_observation_count' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            'starts_on' => ['sometimes', 'nullable', 'date'],
            'ends_on' => ['sometimes', 'nullable', 'date', 'after_or_equal:starts_on'],
            'settings' => ['sometimes', 'array'],
            'members' => $existing ? ['prohibited'] : ['sometimes', 'array', 'max:50'],
            'members.*.user_id' => ['required', 'uuid', 'distinct', TenantRule::exists('users')],
            'members.*.role' => ['required', Rule::in(StudyMember::ROLES)],
            'batch_ids' => $existing ? ['prohibited'] : ['sometimes', 'array', 'max:100'],
            'batch_ids.*' => ['uuid', 'distinct', TenantRule::inOrganization('batches', $org)],
            ...$fields->rules('study', $existing !== null),
        ], [], $fields->attributes('study'));

        // A study type fixes the method (checked when either changes, so a study created before a
        // template revision re-mapped its type stays editable).
        $typeChanged = ! $existing || ($data['study_type_value_id'] ?? null) !== $existing->study_type_value_id || (isset($data['method']) && $data['method'] !== $existing->method);
        if (! empty($data['study_type_value_id']) && $typeChanged) {
            $typeMethod = ClassificationValue::query()->whereKey($data['study_type_value_id'])->value('meta')['method'] ?? null;
            $method = $data['method'] ?? $existing?->method;
            if ($typeMethod && $method !== $typeMethod) {
                throw new DomainRuleViolation('This study type uses the '.str_replace('_', ' & ', $typeMethod).' method.', 'study_type_method_mismatch');
            }
        }
        if (! empty($data['process_node_id'])) {
            $node = ProcessNode::query()->find($data['process_node_id']);
            if ($node && $node->status !== 'active') {
                throw new DomainRuleViolation('The chosen process element is inactive.', 'inactive_scope');
            }
        }
        if (array_key_exists('custom_fields', $data)) {
            $data['custom_fields'] = $fields->normalise('study', $data['custom_fields'], $existing?->custom_fields ?? []);
        }

        return $data;
    }

    private function studyTypeRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            $ok = ClassificationValue::query()->whereKey($value)->where('active', true)
                ->whereIn('scheme_id', ClassificationScheme::query()->where('code', ClassificationScheme::STUDY_TYPE)->select('id'))->exists();
            if (! $ok) {
                $fail('Choose a study type from the workspace configuration.');
            }
        };
    }

    private function uniqueCode(Project $project, ?Study $existing): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($project, $existing) {
            $taken = Study::query()->where('project_id', $project->id)->whereRaw('lower(code) = ?', [mb_strtolower((string) $value)])
                ->when($existing, fn ($q) => $q->whereKeyNot($existing->id))->exists();
            if ($taken) {
                $fail('This code is already used in this project.');
            }
        };
    }
}
