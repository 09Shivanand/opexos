<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Identity\Actions\CreateUser;
use App\Modules\Identity\Actions\SyncUserRoles;
use App\Modules\Identity\Actions\UpdateUser;
use App\Modules\Identity\Http\Requests\StoreUserRequest;
use App\Modules\Identity\Http\Requests\SyncUserRolesRequest;
use App\Modules\Identity\Http\Requests\UpdateUserRequest;
use App\Modules\Identity\Http\Resources\UserResource;
use App\Modules\Identity\Models\User;
use App\Support\Http\ApiResponse;
use App\Support\Http\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class UserController
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', User::class);

        $request->validate(['filter.status' => ['nullable', 'in:active,inactive'], 'filter.role' => ['nullable', 'string', 'max:60']]);

        $query = User::query()->with('roles')
            ->when($request->input('filter.status'), fn ($q, $v) => $q->where('status', $v))
            ->when($request->input('filter.role'), fn ($q, $v) => $q->whereHas('roles', fn ($r) => $r->where('key', $v)));
        ListQuery::search($query, $request, ['name', 'email', 'job_title']);
        ListQuery::sort($query, $request, ['name' => 'name', 'email' => 'email', 'created_at' => 'created_at', 'last_login_at' => 'last_login_at'], 'name');

        return ApiResponse::paginated(ListQuery::paginate($query, $request), UserResource::class);
    }

    public function store(StoreUserRequest $request, CreateUser $create): JsonResponse
    {
        Gate::authorize('create', User::class);
        if ($request->has('roles')) {
            abort_unless($request->user()->hasPermission('roles.assign'), 403, 'You may not assign roles.');
        }

        $user = $create->handle($request->safe()->except('roles'), $request->validated('roles', []));

        return ApiResponse::created(new UserResource($user), 'User created.');
    }

    public function show(User $user): JsonResponse
    {
        Gate::authorize('view', $user);

        return ApiResponse::ok(new UserResource($user->load('roles')));
    }

    public function update(UpdateUserRequest $request, User $user, UpdateUser $update): JsonResponse
    {
        Gate::authorize('update', $user);

        return ApiResponse::ok(new UserResource($update->handle($request->user(), $user, $request->validated())), 'User updated.');
    }

    public function syncRoles(SyncUserRolesRequest $request, User $user, SyncUserRoles $sync): JsonResponse
    {
        Gate::authorize('assignRoles', $user);

        return ApiResponse::ok(new UserResource($sync->handle($user, $request->validated('roles'))), 'Roles updated.');
    }
}
