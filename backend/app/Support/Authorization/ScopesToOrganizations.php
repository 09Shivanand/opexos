<?php

namespace App\Support\Authorization;

use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Query scope: limit a list to the organizations the user holds a permission for.
 * Models define organizationColumn() when the column is not "organization_id".
 */
trait ScopesToOrganizations
{
    public function scopeVisibleTo(Builder $query, User $user, string $permission): Builder
    {
        $scope = $user->organizationScope($permission);
        $column = method_exists($this, 'organizationColumn') ? $this->organizationColumn() : 'organization_id';

        if ($scope === null) {
            return $query;
        }

        return $scope === [] ? $query->whereRaw('false') : $query->whereIn($query->qualifyColumn($column), $scope);
    }
}
