<?php

namespace App\Modules\Organization\Policies;

use App\Modules\Identity\Models\User;
use App\Modules\Organization\Models\OrgUnit;

final class OrgUnitPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('org_units.view');
    }

    public function view(User $user, OrgUnit $unit): bool
    {
        return $user->tenant_id === $unit->tenant_id && $user->hasPermission('org_units.view', $unit->organization_id);
    }

    /** Creation is checked against the target organization. */
    public function create(User $user, string $organizationId): bool
    {
        return $user->hasPermission('org_units.manage', $organizationId);
    }

    public function update(User $user, OrgUnit $unit): bool
    {
        return $user->tenant_id === $unit->tenant_id && $user->hasPermission('org_units.manage', $unit->organization_id);
    }

    public function delete(User $user, OrgUnit $unit): bool
    {
        return $this->update($user, $unit);
    }
}
