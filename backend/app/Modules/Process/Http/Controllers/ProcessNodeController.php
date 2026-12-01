<?php

namespace App\Modules\Process\Http\Controllers;

use App\Modules\Engagement\Models\Study;
use App\Modules\Process\Http\Resources\ProcessNodeResource;
use App\Modules\Process\Models\ProcessLevelType;
use App\Modules\Process\Models\ProcessNode;
use App\Support\Exceptions\DomainRuleViolation;
use App\Support\Http\ApiResponse;
use App\Support\Http\ListQuery;
use App\Support\Tenancy\TenantRule;
use App\Support\Tree\TreeService;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

final class ProcessNodeController
{
    private function tree(): TreeService
    {
        return new TreeService(ProcessNode::class, ProcessLevelType::class, 'process element');
    }

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', ProcessNode::class);
        $request->validate(['filter.organization_id' => ['nullable', 'string'], 'filter.parent_id' => ['nullable', 'string'], 'filter.capturable' => ['nullable', 'in:true,false']]);
        $user = $request->user();
        $scope = $user->organizationScope('processes.view');

        $query = ProcessNode::query()->with('levelType')->withCount('children')
            ->when($scope !== null, fn ($q) => $q->whereIn('organization_id', $scope))
            ->when($request->has('filter.organization_id'), function ($q) use ($request) {
                $v = $request->input('filter.organization_id');
                $v === 'library' ? $q->whereNull('organization_id') : $q->where('organization_id', $v);
            })
            ->when($request->has('filter.parent_id'), function ($q) use ($request) {
                $v = $request->input('filter.parent_id');
                $v === 'root' ? $q->whereNull('parent_id') : $q->where('parent_id', $v);
            })
            ->when($request->input('filter.capturable') === 'true', fn ($q) => $q->whereIn('level_type_id', ProcessLevelType::query()->where('capturable', true)->select('id')));
        ListQuery::search($query, $request, ['name', 'code']);
        ListQuery::sort($query, $request, ['name' => 'name', 'code' => 'code', 'sort_order' => 'sort_order', 'depth' => 'depth'], 'sort_order');

        return ApiResponse::paginated(ListQuery::paginate($query, $request, 100), ProcessNodeResource::class);
    }

    /** Whole process map of an organization (or the library), depth-ordered for tree rendering. */
    public function treeView(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', ProcessNode::class);
        $data = $request->validate(['organization_id' => ['required', 'string']]);
        $orgId = $data['organization_id'] === 'library' ? null : $data['organization_id'];
        abort_unless($orgId === null ? $request->user()->organizationScope('processes.view') === null : $request->user()->hasPermission('processes.view', $orgId), 404);

        $nodes = ProcessNode::query()->with('levelType')->withCount('children')
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId), fn ($q) => $q->whereNull('organization_id'))
            ->orderBy('depth')->orderBy('sort_order')->orderBy('name')->limit(10000)->get();

        return ApiResponse::ok(ProcessNodeResource::collection($nodes)->resolve($request), meta: ['count' => $nodes->count()]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request, null);
        Gate::authorize('create', [ProcessNode::class, $data['organization_id'] ?? null]);

        return ApiResponse::created(new ProcessNodeResource($this->tree()->create($data)->loadCount('children')), 'Process element added.');
    }

    public function show(string $processNode): JsonResponse
    {
        $node = $this->find($processNode);
        Gate::authorize('view', $node);

        return ApiResponse::ok(new ProcessNodeResource($node->load('levelType')->loadCount('children')));
    }

    public function update(Request $request, string $processNode): JsonResponse
    {
        $node = $this->find($processNode);
        Gate::authorize('update', $node);
        $data = $this->validated($request, $node);
        if (array_key_exists('standard_time_ms', $data)) {
            throw new DomainRuleViolation('Standard times are published from a study analysis so their provenance is kept.', 'standard_time_via_publish');
        }

        return ApiResponse::ok(new ProcessNodeResource($this->tree()->update($node, $data)->loadCount('children')), 'Process element saved.');
    }

    public function destroy(string $processNode): JsonResponse
    {
        $node = $this->find($processNode);
        Gate::authorize('delete', $node);
        if (Study::query()->where('process_node_id', $node->id)->exists() || DB::table('observations')->where('process_node_id', $node->id)->exists()) {
            throw new DomainRuleViolation('This element is used by studies or observations. Mark it inactive instead.', 'process_node_in_use');
        }
        $this->tree()->delete($node);

        return ApiResponse::noContent('Process element deleted.');
    }

    private function find(string $id): ProcessNode
    {
        abort_unless(Str::isUuid($id), 404);

        return ProcessNode::query()->findOrFail($id);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?ProcessNode $existing): array
    {
        $org = $existing ? $existing->organization_id : $request->input('organization_id');
        $req = $existing ? 'sometimes' : 'required';

        $data = $request->validate([
            'organization_id' => $existing ? ['prohibited'] : ['nullable', 'uuid', TenantRule::exists('organizations')],
            'parent_id' => ['sometimes', 'nullable', 'uuid', TenantRule::exists('process_nodes')],
            'level_type_id' => [$req, 'uuid', TenantRule::exists('process_level_types')],
            'org_unit_id' => ['sometimes', 'nullable', 'uuid', TenantRule::inOrganization('org_units', $org)],
            'code' => [$req, 'string', 'max:60', 'regex:/^[A-Za-z0-9][A-Za-z0-9._\/-]*$/', $this->uniqueCode($org, $existing)],
            'name' => [$req, 'string', 'max:200'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'default_value_class_value_id' => ['sometimes', 'nullable', 'uuid', TenantRule::exists('classification_values')],
            'default_observation_type_value_id' => ['sometimes', 'nullable', 'uuid', TenantRule::exists('classification_values')],
            'status' => ['sometimes', 'in:active,inactive'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'standard_time_ms' => ['sometimes'],
        ]);

        return $data;
    }

    private function uniqueCode(?string $org, ?ProcessNode $existing): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($org, $existing) {
            $taken = ProcessNode::query()->whereRaw('lower(code) = ?', [mb_strtolower((string) $value)])
                ->when($org, fn ($q) => $q->where('organization_id', $org), fn ($q) => $q->whereNull('organization_id'))
                ->when($existing, fn ($q) => $q->whereKeyNot($existing->id))->exists();
            if ($taken) {
                $fail('This code is already used in this process map.');
            }
        };
    }
}
