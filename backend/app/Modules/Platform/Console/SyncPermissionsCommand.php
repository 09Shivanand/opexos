<?php

namespace App\Modules\Platform\Console;

use App\Modules\Identity\Services\PermissionCatalogue;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Console\Command;

final class SyncPermissionsCommand extends Command
{
    protected $signature = 'opexos:sync-permissions';

    protected $description = 'Sync the permission catalogue and default roles into every workspace';

    public function handle(PermissionCatalogue $catalogue, TenantContext $context): int
    {
        $count = $catalogue->syncCatalogue();
        $this->info("Permission catalogue: {$count} permissions.");

        Tenant::query()->orderBy('slug')->each(function (Tenant $tenant) use ($catalogue, $context) {
            $context->runAs($tenant, fn () => $catalogue->seedTenantRoles($tenant->id));
            $this->line("  ✓ {$tenant->slug}");
        });

        return self::SUCCESS;
    }
}
