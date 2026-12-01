<?php

namespace App\Modules\Organization\Http\Controllers;

use App\Modules\Organization\Actions\SaveOrgLevelType;
use App\Modules\Organization\Http\Requests\OrgLevelTypeRequest;
use App\Modules\Organization\Http\Resources\OrgLevelTypeResource;
use App\Modules\Organization\Models\OrgLevelType;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

final class OrgLevelTypeController
{
    public function index(): JsonResponse
    {
        Gate::authorize('viewAny', OrgLevelType::class);

        return ApiResponse::ok(OrgLevelTypeResource::collection(
            OrgLevelType::query()->orderBy('sort_order')->orderBy('name')->get()
        )->resolve(request()));
    }

    public function store(OrgLevelTypeRequest $request, SaveOrgLevelType $save): JsonResponse
    {
        Gate::authorize('create', OrgLevelType::class);

        return ApiResponse::created(new OrgLevelTypeResource($save->create($request->validated())), 'Level created.');
    }

    public function update(OrgLevelTypeRequest $request, OrgLevelType $orgLevelType, SaveOrgLevelType $save): JsonResponse
    {
        Gate::authorize('update', $orgLevelType);

        return ApiResponse::ok(new OrgLevelTypeResource($save->update($orgLevelType, $request->validated())), 'Level updated.');
    }

    public function destroy(OrgLevelType $orgLevelType, SaveOrgLevelType $save): JsonResponse
    {
        Gate::authorize('delete', $orgLevelType);
        $save->delete($orgLevelType);

        return ApiResponse::noContent('Level deleted.');
    }
}
