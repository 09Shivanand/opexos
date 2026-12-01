<?php

namespace App\Modules\Improvement\Models;

use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Readers (viewers) see only published items; people who manage or approve them see work in
 * progress too, but only in the organizations where they hold that permission.
 */
trait PublishedForReaders
{
    /** @param list<string> $workingPermissions */
    protected static function limitToPublished(Builder $query, User $user, array $workingPermissions, array $published): Builder
    {
        $orgs = [];
        foreach ($workingPermissions as $permission) {
            $scope = $user->organizationScope($permission);
            if ($scope === null) {
                return $query;
            }
            array_push($orgs, ...$scope);
        }

        return $query->where(fn ($q) => $q->whereIn($q->qualifyColumn('status'), $published)
            ->when($orgs !== [], fn ($w) => $w->orWhereIn($q->qualifyColumn('organization_id'), array_values(array_unique($orgs)))));
    }
}
