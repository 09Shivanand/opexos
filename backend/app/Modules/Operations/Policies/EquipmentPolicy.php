<?php

namespace App\Modules\Operations\Policies;

use App\Support\Authorization\OrganizationScopedPolicy;

final class EquipmentPolicy extends OrganizationScopedPolicy
{
    protected function prefix(): string
    {
        return 'equipment';
    }
}
