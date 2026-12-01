<?php

namespace App\Modules\Platform\Actions;

use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Configuration\Actions\ApplyIndustryTemplate;
use App\Modules\Configuration\Services\TemplateRegistry;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\PermissionCatalogue;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Creates a workspace with its default roles, the generic template (hierarchy and process levels,
 * classifications, KPI library, report templates) and its first Tenant Admin. Industry templates
 * are applied afterwards and never require code changes.
 */
final class ProvisionTenant
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly PermissionCatalogue $catalogue,
        private readonly AuditLogger $audit,
        private readonly TemplateRegistry $templates,
        private readonly ApplyIndustryTemplate $applyTemplate,
    ) {}

    /**
     * @param  array{slug: string, name: string, locale?: string, timezone?: string, currency?: string, unit_system?: string, date_format?: string, is_demo?: bool, branding?: array<string, mixed>}  $tenantData
     * @param  array{name: string, email: string, password: string}  $admin
     * @return array{tenant: Tenant, admin: User}
     */
    public function handle(array $tenantData, array $admin, ?User $actor = null): array
    {
        return DB::transaction(function () use ($tenantData, $admin, $actor) {
            $tenant = Tenant::create(array_merge(config('opexos.tenant_defaults'), $tenantData, [
                'slug' => strtolower($tenantData['slug']),
            ]));

            $this->catalogue->syncCatalogue();

            $adminUser = $this->context->runAs($tenant, function () use ($tenant, $admin, $actor) {
                $this->catalogue->seedTenantRoles($tenant->id);
                // Every workspace starts from the industry-neutral generic template.
                $this->applyTemplate->handle($this->templates->ensurePublished('generic'), $actor);

                $user = User::create($admin);
                DB::table('user_roles')->insert([
                    'id' => (string) Str::uuid7(),
                    'tenant_id' => $tenant->id,
                    'user_id' => $user->id,
                    'role_id' => Role::query()->where('key', 'tenant_admin')->value('id'),
                    'created_at' => now(),
                ]);

                $this->audit->record('tenant.provisioned', null, null, ['slug' => $tenant->slug, 'name' => $tenant->name], ['admin_email' => $user->email], $actor);

                return $user;
            });

            return ['tenant' => $tenant, 'admin' => $adminUser];
        });
    }
}
