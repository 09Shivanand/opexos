<?php

namespace Tests\Feature\Tenancy;

use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Models\User;
use App\Modules\Organization\Actions\CreateOrgUnit;
use App\Modules\Organization\Models\Organization;
use App\Modules\Organization\Models\OrgLevelType;
use App\Modules\Organization\Models\OrgUnit;
use App\Modules\Tenancy\Models\Tenant;
use Tests\TestCase;

/**
 * Mandatory isolation suite (docs/architecture/02-multi-tenancy.md §6).
 * Every tenant-owned resource must appear here.
 */
class TenantIsolationTest extends TestCase
{
    private Tenant $a;

    private Tenant $b;

    private User $adminA;

    private User $adminB;

    /** @var array<string, string> ids of tenant B resources */
    private array $bIds = [];

    protected function setUp(): void
    {
        parent::setUp();
        [$this->a, $this->adminA] = $this->makeTenant('tenant-a');
        [$this->b, $this->adminB] = $this->makeTenant('tenant-b');

        $this->inTenant($this->a, fn () => $this->seedTenantData('A'));
        $this->bIds = $this->inTenant($this->b, fn () => $this->seedTenantData('B'));
    }

    /** @return array<string, string> */
    private function seedTenantData(string $label): array
    {
        $org = Organization::factory()->create(['code' => "ORG-{$label}", 'name' => "Org {$label}"]);
        $site = OrgLevelType::query()->where('code', 'site')->firstOrFail();
        $unit = app(CreateOrgUnit::class)->handle(['organization_id' => $org->id, 'level_type_id' => $site->id, 'code' => "SITE-{$label}", 'name' => "Site {$label}"]);

        return [
            'organizations' => $org->id,
            'org-units' => $unit->id,
            'org-level-types' => $site->id,
            'users' => User::query()->where('email', 'like', 'admin@%')->value('id'),
            'roles' => Role::query()->where('key', 'consultant')->value('id'),
        ];
    }

    public function test_list_endpoints_only_return_the_callers_tenant(): void
    {
        $this->actingAsUser($this->adminA);

        foreach (['organizations', 'org-units', 'org-level-types', 'users', 'roles', 'audit-logs'] as $resource) {
            $ids = collect($this->getJson("/api/v1/{$resource}?per_page=100")->assertOk()->json('data'))->pluck('id');
            $this->assertNotEmpty($ids, "{$resource} should list tenant A data");
            foreach ($this->bIds as $bId) {
                $this->assertNotContains($bId, $ids, "{$resource} leaked a tenant B row");
            }
        }

        $names = collect($this->getJson('/api/v1/organizations')->json('data'))->pluck('name')->all();
        $this->assertSame(['Org A'], $names);
    }

    public function test_reading_another_tenants_resource_returns_404(): void
    {
        $this->actingAsUser($this->adminA);

        foreach (['organizations', 'org-units', 'users'] as $resource) {
            $this->getJson("/api/v1/{$resource}/{$this->bIds[$resource]}")
                ->assertNotFound()->assertJsonPath('error.code', 'not_found');
        }
    }

    public function test_modifying_or_deleting_another_tenants_resource_returns_404_and_changes_nothing(): void
    {
        $this->actingAsUser($this->adminA);

        $this->patchJson("/api/v1/organizations/{$this->bIds['organizations']}", ['name' => 'Hacked'])->assertNotFound();
        $this->deleteJson("/api/v1/organizations/{$this->bIds['organizations']}")->assertNotFound();
        $this->patchJson("/api/v1/org-units/{$this->bIds['org-units']}", ['name' => 'Hacked'])->assertNotFound();
        $this->deleteJson("/api/v1/org-units/{$this->bIds['org-units']}")->assertNotFound();
        $this->patchJson("/api/v1/org-level-types/{$this->bIds['org-level-types']}", ['name' => 'Hacked'])->assertNotFound();
        $this->patchJson("/api/v1/users/{$this->bIds['users']}", ['name' => 'Hacked'])->assertNotFound();
        $this->putJson("/api/v1/users/{$this->bIds['users']}/roles", ['roles' => []])->assertNotFound();
        $this->putJson("/api/v1/roles/{$this->bIds['roles']}/permissions", ['permissions' => []])->assertNotFound();

        $this->inTenant($this->b, function () {
            $this->assertSame('Org B', Organization::query()->find($this->bIds['organizations'])->name);
            $this->assertSame('Site B', OrgUnit::query()->find($this->bIds['org-units'])->name);
            $this->assertSame('Site', OrgLevelType::query()->find($this->bIds['org-level-types'])->name);
        });
    }

    public function test_references_to_another_tenants_records_are_rejected_on_create(): void
    {
        $this->actingAsUser($this->adminA);
        $levelA = $this->inTenant($this->a, fn () => OrgLevelType::query()->where('code', 'site')->value('id'));

        $this->postJson('/api/v1/org-units', [
            'organization_id' => $this->bIds['organizations'],
            'level_type_id' => $levelA,
            'code' => 'X1', 'name' => 'Sneaky',
        ])->assertStatus(422)->assertJsonValidationErrors(['organization_id'], 'error.details');

        $this->postJson('/api/v1/users', [
            'name' => 'Sneaky', 'email' => 'sneaky@a.test', 'password' => 'Password-12345',
            'roles' => [['role_id' => $this->bIds['roles']]],
        ])->assertStatus(422)->assertJsonValidationErrors(['roles.0.role_id'], 'error.details');
    }

    public function test_a_forged_tenant_id_in_the_payload_is_ignored(): void
    {
        $this->actingAsUser($this->adminA);

        $id = $this->postJson('/api/v1/organizations', ['code' => 'NEW', 'name' => 'New Co', 'tenant_id' => $this->b->id])
            ->assertCreated()->json('data.id');

        $this->inTenant($this->a, fn () => $this->assertNotNull(Organization::query()->find($id)));
        $this->inTenant($this->b, fn () => $this->assertNull(Organization::query()->find($id)));
    }

    public function test_a_token_cannot_be_used_against_another_workspace(): void
    {
        $this->actingAsUser($this->adminA, 'tenant-b')
            ->getJson('/api/v1/organizations')
            ->assertForbidden()->assertJsonPath('error.code', 'tenant_mismatch');
    }

    public function test_a_token_cannot_be_used_on_another_workspaces_subdomain(): void
    {
        $this->actingAsUser($this->adminA, '');

        $this->getJson('http://tenant-b.opexos.test/api/v1/organizations')->assertForbidden()->assertJsonPath('error.code', 'tenant_mismatch');
        $this->getJson('http://tenant-a.opexos.test/api/v1/organizations')->assertOk();
    }

    public function test_the_token_decides_the_tenant_when_no_workspace_is_claimed(): void
    {
        $this->actingAsUser($this->adminA, '');

        $this->getJson('/api/v1/workspace')->assertOk()->assertJsonPath('data.slug', 'tenant-a');
    }

    public function test_platform_admins_cannot_read_workspace_data(): void
    {
        $root = $this->makePlatformAdmin();

        $this->actingAsUser($root)->getJson('/api/v1/organizations')->assertForbidden();
    }
}
