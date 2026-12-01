<?php

namespace App\Modules\Organization\Http\Controllers;

use App\Modules\Organization\Actions\DeleteOrganization;
use App\Modules\Organization\Http\Requests\OrganizationRequest;
use App\Modules\Organization\Http\Resources\OrganizationResource;
use App\Modules\Organization\Models\Organization;
use App\Support\Http\ApiResponse;
use App\Support\Http\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class OrganizationController
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Organization::class);
        $request->validate(['filter.status' => ['nullable', 'in:active,archived']]);

        $query = Organization::query()
            ->withinScope($request->user()->organizationScope('organizations.view'))
            ->withCount('orgUnits')
            ->when($request->input('filter.status'), fn ($q, $v) => $q->where('status', $v));
        ListQuery::search($query, $request, ['name', 'code']);
        ListQuery::sort($query, $request, ['name' => 'name', 'code' => 'code', 'created_at' => 'created_at'], 'name');

        return ApiResponse::paginated(ListQuery::paginate($query, $request), OrganizationResource::class);
    }

    public function store(OrganizationRequest $request): JsonResponse
    {
        Gate::authorize('create', Organization::class);

        $organization = Organization::create($request->validated());

        return ApiResponse::created(new OrganizationResource($organization), 'Organization created.');
    }

    public function show(Organization $organization): JsonResponse
    {
        Gate::authorize('view', $organization);

        return ApiResponse::ok(new OrganizationResource($organization->loadCount('orgUnits')));
    }

    public function update(OrganizationRequest $request, Organization $organization): JsonResponse
    {
        Gate::authorize('update', $organization);

        $organization->fill($request->validated())->save();

        return ApiResponse::ok(new OrganizationResource($organization->loadCount('orgUnits')), 'Organization updated.');
    }

    public function destroy(Organization $organization, DeleteOrganization $delete): JsonResponse
    {
        Gate::authorize('delete', $organization);
        $delete->handle($organization);

        return ApiResponse::noContent('Organization deleted.');
    }
}
