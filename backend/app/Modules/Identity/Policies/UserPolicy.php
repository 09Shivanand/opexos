<?php

namespace App\Modules\Identity\Policies;

use App\Modules\Identity\Models\User;

final class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->hasPermission('users.view');
    }

    public function view(User $actor, User $user): bool
    {
        return $actor->tenant_id === $user->tenant_id && ($actor->is($user) || $actor->hasPermission('users.view'));
    }

    public function create(User $actor): bool
    {
        return $actor->hasPermission('users.manage');
    }

    public function update(User $actor, User $user): bool
    {
        return $actor->tenant_id === $user->tenant_id && $actor->hasPermission('users.manage');
    }

    public function assignRoles(User $actor, User $user): bool
    {
        return $actor->tenant_id === $user->tenant_id && $actor->hasPermission('roles.assign');
    }
}
