<?php

namespace App\Modules\Operations\Policies;

use App\Support\Authorization\OrganizationScopedPolicy;

final class ShiftPolicy extends OrganizationScopedPolicy
{
    protected function prefix(): string
    {
        return 'teams';
    }
}
