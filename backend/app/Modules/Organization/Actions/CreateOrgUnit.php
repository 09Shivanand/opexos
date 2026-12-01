<?php

namespace App\Modules\Organization\Actions;

use App\Modules\Organization\Models\OrgLevelType;
use App\Modules\Organization\Models\OrgUnit;
use App\Support\Tree\TreeService;

final class CreateOrgUnit
{
    /** @param array<string, mixed> $data validated input */
    public function handle(array $data): OrgUnit
    {
        return (new TreeService(OrgUnit::class, OrgLevelType::class, 'org unit'))->create($data);
    }
}
