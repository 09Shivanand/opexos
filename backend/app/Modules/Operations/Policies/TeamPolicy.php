<?php

namespace App\Modules\Operations\Policies;

use App\Support\Authorization\OrganizationScopedPolicy;

final class TeamPolicy extends OrganizationScopedPolicy
{
    protected function prefix(): string
    {
        return 'teams';
    }
}
