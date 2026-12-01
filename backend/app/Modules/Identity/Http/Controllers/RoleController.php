<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Identity\Actions\SyncRolePermissions;
use App\Modules\Identity\Http\Resources\RoleResource;
use App\Modules\Identity\Models\Permission;
use App\Modules\Identity\Models\Role;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class RoleController
{
    public function index(): JsonResponse
    {
        Gate::authorize('viewAny', Role::class);

        $counts = DB::table('user_roles')->selectRaw('role_id, count(distinct user_id) as c')->groupBy('role_id')->pluck('c', 'role_id');
        $roles = Role::query()->with('permissions')->orderByDesc('is_system')->orderBy('name')->get()
            ->each(fn (Role $role) => $role->setAttribute('users_count', (int) ($counts[$role->id] ?? 0)));

        return ApiResponse::ok(RoleResource::collection($roles)->resolve(request()));
    }

    public function permissions(): JsonResponse
    {
        Gate::authorize('viewAny', Role::class);

        return ApiResponse::ok(
            Permission::query()->orderBy('module')->orderBy('key')->get(['key', 'module', 'description'])
        );
    }

    public function updatePermissions(Request $request, Role $role, SyncRolePermissions $sync): JsonResponse
    {
        Gate::authorize('updatePermissions', $role);

        $data = $request->validate([
            'permissions' => ['present', 'array'],
            'permissions.*' => ['string', Rule::exists('permissions', 'key')],
        ]);

        return ApiResponse::ok(new RoleResource($sync->handle($role, $data['permissions'])), 'Role permissions updated.');
    }
}
