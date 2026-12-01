<?php

namespace Database\Seeders;

use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Models\User;
use App\Modules\Organization\Actions\CreateOrgUnit;
use App\Modules\Organization\Models\Organization;
use App\Modules\Organization\Models\OrgLevelType;
use App\Modules\Platform\Actions\ProvisionTenant;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\Demo\Scenarios;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Seeds the five SYNTHETIC demonstration workspaces plus a platform administrator, then
 * runs each workspace's Phase 1 scenario (A–E) through the public API.
 * Refuses to run in production unless DEMO_SEED_ALLOWED=true. DEMO_SCENARIOS=false seeds
 * only organisations and people.
 */
class DemoSeeder extends Seeder
{
    public function run(ProvisionTenant $provision, CreateOrgUnit $createUnit, TenantContext $context): void
    {
        if (app()->isProduction() && ! env('DEMO_SEED_ALLOWED', false)) {
            throw new RuntimeException('Demo data is not seeded in production (set DEMO_SEED_ALLOWED=true to override).');
        }

        $password = (string) env('DEMO_PASSWORD', 'OpExOS-Demo-2026');
        // Analysis, AI and report jobs run inline so the demo is complete when seeding ends.
        config(['queue.default' => 'sync']);

        $context->setPlatform();
        if (! User::query()->where('email', 'platform@opexos.demo')->exists()) {
            $admin = new User(['name' => 'Platform Administrator', 'email' => 'platform@opexos.demo', 'password' => $password]);
            $admin->is_platform_admin = true;
            $admin->save();
        }
        $context->clear();

        foreach (require __DIR__.'/data/demo-tenants.php' as $demo) {
            if (Tenant::query()->where('slug', $demo['slug'])->exists()) {
                $this->command?->line("  • {$demo['slug']} already exists — skipped");

                continue;
            }

            $tenant = $provision->handle(
                ['slug' => $demo['slug'], 'name' => $demo['name'], 'is_demo' => true, 'settings' => ['synthetic_data' => true, 'industry' => $demo['industry']]],
                ['name' => 'Demo Tenant Admin', 'email' => "admin@{$demo['slug']}.demo", 'password' => $password],
            )['tenant'];

            $organizationId = $context->runAs($tenant, function () use ($demo, $password, $createUnit, $tenant) {
                return DB::transaction(function () use ($demo, $password, $createUnit, $tenant) {
                    // Replace the generic levels with this industry's configuration.
                    OrgLevelType::query()->delete();
                    $levels = [];
                    foreach ($demo['levels'] as $i => $level) {
                        $levels[$level['code']] = OrgLevelType::create([
                            'code' => $level['code'], 'name' => $level['name'], 'plural_name' => $level['plural'],
                            'sort_order' => ($i + 1) * 10, 'allows_root' => $level['root'], 'allowed_parent_codes' => $level['parents'],
                        ]);
                    }

                    $organization = Organization::create([
                        'code' => $demo['organization']['code'],
                        'name' => $demo['organization']['name'],
                        'industry_code' => $demo['industry'],
                        'description' => 'Synthetic demonstration organization.',
                    ]);

                    $build = function (array $nodes, ?string $parentId) use (&$build, $levels, $organization, $createUnit) {
                        foreach ($nodes as $i => [$level, $code, $name, $children]) {
                            $unit = $createUnit->handle([
                                'organization_id' => $organization->id,
                                'parent_id' => $parentId,
                                'level_type_id' => $levels[$level]->id,
                                'code' => $code,
                                'name' => $name,
                                'sort_order' => $i,
                            ]);
                            $build($children, $unit->id);
                        }
                    };
                    $build($demo['hierarchy'], null);

                    $this->seedPeople($demo['slug'], $password, $organization, $tenant);

                    return $organization->id;
                });
            });

            if (filter_var(env('DEMO_SCENARIOS', true), FILTER_VALIDATE_BOOL) && isset($demo['scenario'])) {
                $people = $context->runAs($tenant, fn () => collect(['pm' => 'pm', 'consultant' => 'consultant', 'observer' => 'observer', 'sme' => 'sme', 'viewer' => 'viewer', 'executive' => 'executive', 'admin' => 'admin'])
                    ->map(fn ($local) => User::query()->where('email', "{$local}@{$demo['slug']}.demo")->firstOrFail())->all());
                (new Scenarios($tenant, $people, $organizationId))->run($demo['scenario'], $demo['industry']);
            }

            $this->command?->info("  ✓ {$demo['name']} ({$demo['slug']})");
        }
    }

    private function seedPeople(string $slug, string $password, Organization $organization, Tenant $tenant): void
    {
        $people = [
            ['project_manager', 'Priya Raman', 'pm', false],
            ['consultant', 'Arjun Mehta', 'consultant', false],
            ['observer', 'Kavya Iyer', 'observer', false],
            ['sme', 'Rahul Desai', 'sme', false],
            ['customer_viewer', 'Neha Kapoor', 'viewer', true],
            ['executive_viewer', 'Vikram Shah', 'executive', false],
        ];
        $roles = Role::query()->pluck('id', 'key');

        foreach ($people as [$roleKey, $name, $local, $scoped]) {
            $user = User::create(['name' => $name, 'email' => "{$local}@{$slug}.demo", 'password' => $password, 'job_title' => Str::headline($roleKey)]);
            DB::table('user_roles')->insert([
                'id' => (string) Str::uuid7(),
                'tenant_id' => $tenant->id,
                'user_id' => $user->id,
                'role_id' => $roles[$roleKey],
                'organization_id' => $scoped ? $organization->id : null,
                'created_at' => now(),
            ]);
        }
    }
}
