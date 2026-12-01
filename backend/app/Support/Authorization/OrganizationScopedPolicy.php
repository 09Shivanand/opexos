<?php

namespace App\Support\Authorization;

use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Policy for records that belong to one customer organization. "<prefix>.view" and
 * "<prefix>.manage" are checked against the record's organization, so organization-scoped
 * role assignments work automatically.
 */
abstract class OrganizationScopedPolicy
{
    abstract protected function prefix(): string;

    protected function organizationIdOf(Model $model): ?string
    {
        return $model->getAttribute('organization_id');
    }

    public function viewAny(User $user): bool
    {
        return $user->hasPermission($this->prefix().'.view');
    }

    public function view(User $user, Model $model): bool
    {
        return $user->tenant_id === $model->getAttribute('tenant_id')
            && $user->hasPermission($this->prefix().'.view', $this->organizationIdOf($model));
    }

    public function create(User $user, ?string $organizationId = null): bool
    {
        return $user->hasPermission($this->prefix().'.manage', $organizationId);
    }

    public function update(User $user, Model $model): bool
    {
        return $user->tenant_id === $model->getAttribute('tenant_id')
            && $user->hasPermission($this->prefix().'.manage', $this->organizationIdOf($model));
    }

    public function delete(User $user, Model $model): bool
    {
        return $this->update($user, $model);
    }
}
