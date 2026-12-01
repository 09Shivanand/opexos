<?php

namespace App\Modules\Engagement\Policies;

use App\Support\Authorization\OrganizationScopedPolicy;

final class ProjectPolicy extends OrganizationScopedPolicy
{
    protected function prefix(): string
    {
        return 'projects';
    }
}
