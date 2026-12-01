<?php

namespace App\Modules\Organization\Policies;

use App\Modules\Identity\Models\User;
use App\Modules\Organization\Models\OrgLevelType;

final class OrgLevelTypePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('org_units.view') || $user->hasPermission('configuration.manage');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('configuration.manage');
    }

    public function update(User $user, OrgLevelType $level): bool
    {
        return $user->tenant_id === $level->tenant_id && $user->hasPermission('configuration.manage');
    }

    public function delete(User $user, OrgLevelType $level): bool
    {
        return $this->update($user, $level);
    }
}
