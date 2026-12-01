<?php

namespace App\Modules\Organization\Actions;

use App\Modules\Organization\Models\OrgLevelType;
use App\Support\Tree\TreeService;

final class OrgUnitRules
{
    public static function assertLevelFits(OrgLevelType $level, ?OrgLevelType $parentLevel): void
    {
        TreeService::assertLevelFits($level, $parentLevel);
    }
}
