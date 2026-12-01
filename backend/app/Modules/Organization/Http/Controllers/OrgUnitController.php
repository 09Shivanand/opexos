<?php

namespace App\Modules\Organization\Http\Controllers;

use App\Modules\Organization\Actions\CreateOrgUnit;
use App\Modules\Organization\Actions\DeleteOrgUnit;
use App\Modules\Organization\Actions\UpdateOrgUnit;
use App\Modules\Organization\Http\Requests\OrgUnitRequest;
use App\Modules\Organization\Http\Resources\OrgUnitResource;
use App\Modules\Organization\Models\Organization;
use App\Modules\Organization\Models\OrgUnit;
use App\Support\Http\ApiResponse;
use App\Support\Http\ListQuery;
use App\Support\Tenancy\TenantRule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class OrgUnitController
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', OrgUnit::class);
        $request->validate([
            'filter.organization_id' => ['nullable', 'uuid'],
            'filter.parent_id' => ['nullable', 'string'],
            'filter.level_type_id' => ['nullable', 'uuid'],
            'filter.status' => ['nullable', 'in:active,inactive'],
        ]);

        $query = OrgUnit::query()
            ->with('levelType')->withCount('children')
            ->tap(fn ($q) => (new Organization)->scopeWithinScope($q, $request->user()->organizationScope('org_units.view'), 'organization_id'))
            ->when($request->input('filter.organization_id'), fn ($q, $v) => $q->where('organization_id', $v))
            ->when($request->has('filter.parent_id'), function ($q) use ($request) {
                $parent = $request->input('filter.parent_id');
                $parent === 'root' || $parent === null ? $q->whereNull('parent_id') : $q->where('parent_id', $parent);
            })
            ->when($request->input('filter.level_type_id'), fn ($q, $v) => $q->where('level_type_id', $v))
            ->when($request->input('filter.status'), fn ($q, $v) => $q->where('status', $v));
        ListQuery::search($query, $request, ['name', 'code']);
        ListQuery::sort($query, $request, ['name' => 'name', 'code' => 'code', 'depth' => 'depth', 'sort_order' => 'sort_order', 'created_at' => 'created_at'], 'sort_order');

        return ApiResponse::paginated(ListQuery::paginate($query, $request, 50), OrgUnitResource::class);
    }

    /** Whole hierarchy of one organization, as a flat list ordered for tree rendering. */
    public function tree(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', OrgUnit::class);
        $data = $request->validate(['organization_id' => ['required', 'uuid', TenantRule::exists('organizations')]]);
        abort_unless($request->user()->hasPermission('org_units.view', $data['organization_id']), 404);

        $units = OrgUnit::query()->with('levelType')->withCount('children')
            ->where('organization_id', $data['organization_id'])
            ->orderBy('depth')->orderBy('sort_order')->orderBy('name')
            ->limit(5000)
            ->get();

        return ApiResponse::ok(OrgUnitResource::collection($units)->resolve($request), meta: ['count' => $units->count()]);
    }

    public function store(OrgUnitRequest $request, CreateOrgUnit $create): JsonResponse
    {
        Gate::authorize('create', [OrgUnit::class, $request->validated('organization_id')]);

        return ApiResponse::created(new OrgUnitResource($create->handle($request->validated())), 'Org unit created.');
    }

    public function show(OrgUnit $orgUnit): JsonResponse
    {
        Gate::authorize('view', $orgUnit);

        return ApiResponse::ok(new OrgUnitResource($orgUnit->load('levelType')->loadCount('children')));
    }

    public function update(OrgUnitRequest $request, OrgUnit $orgUnit, UpdateOrgUnit $update): JsonResponse
    {
        Gate::authorize('update', $orgUnit);

        return ApiResponse::ok(new OrgUnitResource($update->handle($orgUnit, $request->validated())->loadCount('children')), 'Org unit updated.');
    }

    public function destroy(OrgUnit $orgUnit, DeleteOrgUnit $delete): JsonResponse
    {
        Gate::authorize('delete', $orgUnit);
        $delete->handle($orgUnit);

        return ApiResponse::noContent('Org unit deleted.');
    }
}
