<?php

namespace App\Modules\Organization\Actions;

use App\Modules\Organization\Models\OrgLevelType;
use App\Modules\Organization\Models\OrgUnit;
use App\Support\Tree\TreeService;

final class DeleteOrgUnit
{
    public function handle(OrgUnit $unit): void
    {
        (new TreeService(OrgUnit::class, OrgLevelType::class, 'org unit'))->delete($unit);
    }
}
