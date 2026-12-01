<?php

namespace Tests\Feature\Platform;

use App\Modules\Identity\Models\PersonalAccessToken;
use App\Modules\Identity\Models\Role;
use App\Modules\Organization\Models\OrgLevelType;
use App\Modules\Tenancy\Models\Tenant;
use Tests\TestCase;

class ProvisionTenantTest extends TestCase
{
    public function test_platform_admin_provisions_a_ready_to_use_workspace(): void
    {
        $root = $this->makePlatformAdmin();

        $this->actingAsUser($root)->postJson('/api/v1/platform/tenants', [
            'slug' => 'paper-mill-co', 'name' => 'Paper Mill Co', 'timezone' => 'Europe/Helsinki', 'currency' => 'EUR',
            'admin' => ['name' => 'Aino', 'email' => 'aino@paper.test', 'password' => 'Strong-Password-1'],
        ])->assertCreated()
            ->assertJsonPath('data.tenant.slug', 'paper-mill-co')
            ->assertJsonPath('data.tenant.timezone', 'Europe/Helsinki')
            ->assertJsonPath('data.tenant.currency', 'EUR')
            ->assertJsonPath('data.admin.email', 'aino@paper.test');

        $tenant = Tenant::query()->where('slug', 'paper-mill-co')->firstOrFail();
        $this->inTenant($tenant, function () {
            $this->assertSame(count(config('permissions.roles')), Role::query()->count());
            $this->assertSame(9, OrgLevelType::query()->count(), 'generic template levels');
            $this->assertTrue(\App\Modules\Configuration\Models\ClassificationScheme::query()->where('code', 'motion')->exists());
            $this->assertTrue(\App\Modules\Kpi\Models\KpiDefinition::query()->where('code', 'avg_cycle_time')->exists());
            $this->assertSame(count(config('permissions.catalogue')), Role::query()->where('key', 'tenant_admin')->first()->permissions()->count());
        });

        $this->defaultHeaders = [];
        $this->withHeaders(['X-Tenant' => 'paper-mill-co'])
            ->postJson('/api/v1/auth/login', ['email' => 'aino@paper.test', 'password' => 'Strong-Password-1'])->assertOk();
    }

    public function test_defaults_come_from_configuration(): void
    {
        $this->makePlatformAdmin();
        [$tenant] = $this->makeTenant('defaults');

        $this->assertSame(config('opexos.tenant_defaults.timezone'), $tenant->timezone);
        $this->assertSame(config('opexos.tenant_defaults.currency'), $tenant->currency);
    }

    public function test_slugs_are_validated(): void
    {
        $root = $this->makePlatformAdmin();
        $this->makeTenant('taken');
        $admin = ['name' => 'A', 'email' => 'a@a.test', 'password' => 'Strong-Password-1'];

        $this->actingAsUser($root);
        foreach (['taken', 'Has Spaces', 'api', '-bad'] as $slug) {
            $this->postJson('/api/v1/platform/tenants', ['slug' => $slug, 'name' => 'X', 'admin' => $admin])
                ->assertStatus(422)->assertJsonValidationErrors(['slug'], 'error.details');
        }
    }

    public function test_tenant_users_cannot_use_platform_routes(): void
    {
        [, $admin] = $this->makeTenant('acme');

        $this->actingAsUser($admin)->getJson('/api/v1/platform/tenants')->assertForbidden();
    }

    public function test_suspending_a_workspace_revokes_all_of_its_tokens(): void
    {
        $root = $this->makePlatformAdmin();
        [$tenant, $admin] = $this->makeTenant('acme');
        $admin->issueToken('laptop', now()->addHour());

        $this->actingAsUser($root)->patchJson("/api/v1/platform/tenants/{$tenant->id}", ['status' => 'suspended'])
            ->assertOk()->assertJsonPath('data.status', 'suspended');

        $this->assertSame(0, PersonalAccessToken::query()->where('tenant_id', $tenant->id)->count());
        $this->getJson('/api/v1/platform/tenants')->assertOk()->assertJsonPath('data.0.status', 'suspended');
    }

    public function test_operators_can_revoke_sessions_of_one_workspace(): void
    {
        [$a, $adminA] = $this->makeTenant('alpha');
        [$b, $adminB] = $this->makeTenant('beta');
        foreach ([[$adminA, 'alpha'], [$adminB, 'beta']] as [$u, $ws]) {
            $this->postJson('/api/v1/auth/login', ['email' => $u->email, 'password' => self::PASSWORD, 'device_name' => 't'], ['X-Tenant' => $ws])->assertOk();
        }
        $this->assertSame(\Illuminate\Console\Command::INVALID, \Illuminate\Support\Facades\Artisan::call('opexos:revoke-sessions'));
        $this->assertSame(0, \Illuminate\Support\Facades\Artisan::call('opexos:revoke-sessions', ['--workspace' => 'alpha', '--reason' => 'Leaked token']));
        $this->assertSame(0, \Illuminate\Support\Facades\DB::table('personal_access_tokens')->where('tenant_id', $a->id)->count());
        $this->assertSame(1, \Illuminate\Support\Facades\DB::table('personal_access_tokens')->where('tenant_id', $b->id)->count());
        $this->assertTrue($this->inTenant($a, fn () => \Illuminate\Support\Facades\DB::table('audit_logs')->where('event', 'workspace.sessions_revoked')->exists()));
    }
}
