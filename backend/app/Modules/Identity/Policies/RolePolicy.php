<?php

namespace App\Modules\Identity\Policies;

use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Models\User;

final class RolePolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->hasPermission('roles.view');
    }

    public function updatePermissions(User $actor, Role $role): bool
    {
        return $actor->tenant_id === $role->tenant_id && $actor->hasPermission('roles.manage');
    }
}
