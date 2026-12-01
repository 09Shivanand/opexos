<?php

namespace App\Modules\Organization\Actions;

use App\Modules\Organization\Models\OrgLevelType;
use App\Modules\Organization\Models\OrgUnit;
use App\Support\Tree\TreeService;

/**
 * Edits an org unit, including moving it (with its whole subtree) under a new parent.
 */
final class UpdateOrgUnit
{
    /** @param array<string, mixed> $data validated input */
    public function handle(OrgUnit $unit, array $data): OrgUnit
    {
        return (new TreeService(OrgUnit::class, OrgLevelType::class, 'org unit'))->update($unit, $data);
    }
}
