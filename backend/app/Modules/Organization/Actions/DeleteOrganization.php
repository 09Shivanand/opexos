<?php

namespace App\Modules\Organization\Actions;

use App\Modules\Organization\Models\Organization;
use App\Support\Exceptions\DomainRuleViolation;
use Illuminate\Support\Facades\DB;

final class DeleteOrganization
{
    public function handle(Organization $organization): void
    {
        DB::transaction(function () use ($organization) {
            if ($organization->orgUnits()->exists()) {
                throw new DomainRuleViolation('This organization still has org units. Archive it instead, or remove its hierarchy first.', 'has_org_units');
            }
            DB::table('user_roles')->where('organization_id', $organization->id)->delete();
            $organization->delete();
        });
    }
}
