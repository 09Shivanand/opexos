<?php

namespace App\Modules\Operations\Policies;

use App\Support\Authorization\OrganizationScopedPolicy;

final class BatchPolicy extends OrganizationScopedPolicy
{
    protected function prefix(): string
    {
        return 'batches';
    }
}
