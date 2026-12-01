<?php

namespace App\Modules\Operations\Policies;

use App\Support\Authorization\OrganizationScopedPolicy;

final class LocationPolicy extends OrganizationScopedPolicy
{
    protected function prefix(): string
    {
        return 'locations';
    }
}
