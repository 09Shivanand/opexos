<?php

namespace App\Modules\Operations\Policies;

use App\Support\Authorization\OrganizationScopedPolicy;

final class OperatorPolicy extends OrganizationScopedPolicy
{
    protected function prefix(): string
    {
        return 'operators';
    }
}
