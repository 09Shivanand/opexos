<?php

namespace App\Modules\Organization\Policies;

use App\Modules\Identity\Models\User;
use App\Modules\Organization\Models\Organization;

final class OrganizationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('organizations.view');
    }

    public function view(User $user, Organization $organization): bool
    {
        return $user->tenant_id === $organization->tenant_id && $user->hasPermission('organizations.view', $organization->id);
    }

    public function create(User $user): bool
    {
        // Creating a customer is a workspace-level act: requires the unrestricted grant.
        return $user->hasPermission('organizations.manage') && $user->organizationScope('organizations.manage') === null;
    }

    public function update(User $user, Organization $organization): bool
    {
        return $user->tenant_id === $organization->tenant_id && $user->hasPermission('organizations.manage', $organization->id);
    }

    public function delete(User $user, Organization $organization): bool
    {
        return $this->update($user, $organization) && $user->organizationScope('organizations.manage') === null;
    }
}
