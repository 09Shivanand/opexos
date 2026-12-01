<?php

namespace Tests\Feature\Authorization;

use App\Modules\Identity\Models\Role;
use App\Modules\Organization\Models\Organization;
use App\Modules\Organization\Models\OrgLevelType;
use Tests\TestCase;

class PermissionTest extends TestCase
{
    public function test_roles_without_permission_are_forbidden(): void
    {
        [$tenant] = $this->makeTenant('acme');
        $observer = $this->makeUser($tenant, 'observer');
        $org = $this->inTenant($tenant, fn () => Organization::factory()->create());
        $level = $this->inTenant($tenant, fn () => OrgLevelType::query()->where('code', 'site')->value('id'));

        $this->actingAsUser($observer);
        $this->getJson('/api/v1/org-units')->assertOk();
        $this->postJson('/api/v1/org-units', ['organization_id' => $org->id, 'level_type_id' => $level, 'code' => 'S1', 'name' => 'Site'])
            ->assertForbidden()->assertJsonPath('error.code', 'forbidden');
        $this->postJson('/api/v1/organizations', ['code' => 'X', 'name' => 'X'])->assertForbidden();
        $this->getJson('/api/v1/users')->assertForbidden();
        $this->getJson('/api/v1/audit-logs')->assertForbidden();
        $this->postJson('/api/v1/org-level-types', ['code' => 'zone', 'name' => 'Zone', 'plural_name' => 'Zones'])->assertForbidden();
    }

    public function test_organization_scoped_roles_only_see_their_customer(): void
    {
        [$tenant] = $this->makeTenant('consultancy');
        [$paper, $chem] = $this->inTenant($tenant, fn () => [
            Organization::factory()->create(['name' => 'Paper Co']),
            Organization::factory()->create(['name' => 'Chem Co']),
        ]);
        $viewer = $this->makeUser($tenant, 'customer_viewer', $paper->id);

        $this->actingAsUser($viewer);
        $this->assertSame(['Paper Co'], collect($this->getJson('/api/v1/organizations')->assertOk()->json('data'))->pluck('name')->all());
        $this->getJson("/api/v1/organizations/{$paper->id}")->assertOk();
        $this->getJson("/api/v1/organizations/{$chem->id}")->assertForbidden();
        $this->getJson("/api/v1/org-units/tree?organization_id={$chem->id}")->assertNotFound();

        $session = $this->getJson('/api/v1/auth/me')->json('data');
        $this->assertSame([$paper->id], $session['permission_scopes']['organizations.view']);
    }

    public function test_changing_a_roles_permissions_takes_effect_immediately(): void
    {
        [$tenant, $admin] = $this->makeTenant('acme');
        $observer = $this->makeUser($tenant, 'observer');
        $role = $this->inTenant($tenant, fn () => Role::query()->where('key', 'observer')->first());

        $this->actingAsUser($observer)->getJson('/api/v1/users')->assertForbidden();

        $this->actingAsUser($admin)->putJson("/api/v1/roles/{$role->id}/permissions", [
            'permissions' => ['organizations.view', 'org_units.view', 'users.view'],
        ])->assertOk()->assertJsonPath('data.permissions', ['org_units.view', 'organizations.view', 'users.view']);

        $this->actingAsUser($observer)->getJson('/api/v1/users')->assertOk();
    }

    public function test_the_tenant_admin_role_is_locked(): void
    {
        [$tenant, $admin] = $this->makeTenant('acme');
        $role = $this->inTenant($tenant, fn () => Role::query()->where('key', 'tenant_admin')->first());

        $this->actingAsUser($admin)->putJson("/api/v1/roles/{$role->id}/permissions", ['permissions' => []])
            ->assertStatus(409)->assertJsonPath('error.code', 'role_locked');
    }

    public function test_the_last_tenant_admin_cannot_be_removed_or_deactivated(): void
    {
        [$tenant, $admin] = $this->makeTenant('acme');
        $consultantRole = $this->inTenant($tenant, fn () => Role::query()->where('key', 'consultant')->value('id'));

        $this->actingAsUser($admin)->putJson("/api/v1/users/{$admin->id}/roles", ['roles' => [['role_id' => $consultantRole]]])
            ->assertStatus(409)->assertJsonPath('error.code', 'last_tenant_admin');
        $this->patchJson("/api/v1/users/{$admin->id}", ['status' => 'inactive'])
            ->assertStatus(409)->assertJsonPath('error.code', 'cannot_deactivate_self');

        $this->actingAsUser($admin)->getJson('/api/v1/auth/me')->assertJsonPath('data.user.roles.0.key', 'tenant_admin');
    }

    public function test_tenant_admin_can_manage_users_and_roles(): void
    {
        [$tenant, $admin] = $this->makeTenant('acme');
        $org = $this->inTenant($tenant, fn () => Organization::factory()->create());
        $viewerRole = $this->inTenant($tenant, fn () => Role::query()->where('key', 'customer_viewer')->value('id'));

        $this->actingAsUser($admin);
        $user = $this->postJson('/api/v1/users', [
            'name' => 'Client Person', 'email' => 'client@acme.test', 'password' => 'Client-Password-1',
            'roles' => [['role_id' => $viewerRole, 'organization_id' => $org->id]],
        ])->assertCreated()->assertJsonPath('data.roles.0.organization_id', $org->id)->json('data');

        $this->postJson('/api/v1/users', ['name' => 'Dup', 'email' => 'CLIENT@acme.test', 'password' => 'Client-Password-1'])
            ->assertStatus(422)->assertJsonValidationErrors(['email'], 'error.details');
        $this->postJson('/api/v1/users', ['name' => 'Weak', 'email' => 'weak@acme.test', 'password' => 'short'])
            ->assertStatus(422)->assertJsonValidationErrors(['password'], 'error.details');

        $this->patchJson("/api/v1/users/{$user['id']}", ['status' => 'inactive'])->assertOk()->assertJsonPath('data.status', 'inactive');
        $this->getJson('/api/v1/users?filter[status]=inactive')->assertOk()->assertJsonCount(1, 'data');

        $this->postJson('/api/v1/auth/login', ['email' => 'client@acme.test', 'password' => 'Client-Password-1'])
            ->assertStatus(403)->assertJsonPath('error.code', 'account_inactive');
    }

    public function test_deactivating_a_user_revokes_their_tokens(): void
    {
        [$tenant, $admin] = $this->makeTenant('acme');
        $consultant = $this->makeUser($tenant, 'consultant');

        $this->actingAsUser($consultant);
        $consultantHeaders = $this->defaultHeaders;
        $this->getJson('/api/v1/auth/me')->assertOk();

        $this->actingAsUser($admin)->patchJson("/api/v1/users/{$consultant->id}", ['status' => 'inactive'])->assertOk();

        $this->app['auth']->forgetGuards();
        $this->withHeaders($consultantHeaders)->getJson('/api/v1/auth/me')->assertStatus(401);
    }
}
