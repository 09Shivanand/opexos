<?php

namespace Tests\Feature\Organization;

use App\Modules\Identity\Models\User;
use App\Modules\Organization\Models\Organization;
use App\Modules\Organization\Models\OrgLevelType;
use App\Modules\Organization\Models\OrgUnit;
use App\Modules\Tenancy\Models\Tenant;
use Tests\TestCase;

class OrgUnitTest extends TestCase
{
    private Tenant $tenant;

    private User $admin;

    private Organization $org;

    /** @var array<string, string> level code => id */
    private array $levels;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->tenant, $this->admin] = $this->makeTenant('acme');
        $this->org = $this->inTenant($this->tenant, fn () => Organization::factory()->create());
        $this->levels = $this->inTenant($this->tenant, fn () => OrgLevelType::query()->pluck('id', 'code')->all());
        $this->actingAsUser($this->admin);
    }

    private function create(string $level, string $code, ?string $parentId = null, ?string $orgId = null)
    {
        return $this->postJson('/api/v1/org-units', [
            'organization_id' => $orgId ?? $this->org->id,
            'parent_id' => $parentId,
            'level_type_id' => $this->levels[$level],
            'code' => $code,
            'name' => ucfirst($level).' '.$code,
        ]);
    }

    public function test_builds_a_hierarchy_following_level_rules(): void
    {
        $site = $this->create('site', 'S1')->assertCreated()->assertJsonPath('data.depth', 0)->json('data.id');
        $plant = $this->create('plant', 'P1', $site)->assertCreated()->assertJsonPath('data.depth', 1)->json('data.id');
        // Customers may skip levels: department directly under plant (no building).
        $dept = $this->create('department', 'D1', $plant)->assertCreated()
            ->assertJsonPath('data.ancestor_ids', [$site, $plant])
            ->assertJsonPath('data.level.code', 'department')->json('data.id');

        $this->getJson("/api/v1/org-units/{$site}")->assertOk()->assertJsonPath('data.children_count', 1);
        $tree = $this->getJson("/api/v1/org-units/tree?organization_id={$this->org->id}")->assertOk();
        $this->assertSame([$site, $plant, $dept], collect($tree->json('data'))->pluck('id')->all());
        $this->assertSame(3, $tree->json('meta.count'));
    }

    public function test_rejects_levels_in_the_wrong_place(): void
    {
        $this->create('department', 'D1')->assertStatus(409)->assertJsonPath('error.code', 'invalid_hierarchy_level');

        $site = $this->create('site', 'S1')->json('data.id');
        $this->create('work_center', 'W1', $site)->assertStatus(409)
            ->assertJsonPath('message', 'A Work Center cannot be placed under a Site.');
    }

    public function test_parent_must_belong_to_the_same_organization(): void
    {
        $other = $this->inTenant($this->tenant, fn () => Organization::factory()->create());
        $site = $this->create('site', 'S1')->json('data.id');

        $this->create('plant', 'P1', $site, $other->id)->assertStatus(409)->assertJsonPath('error.code', 'parent_organization_mismatch');
    }

    public function test_codes_are_unique_per_organization_case_insensitively(): void
    {
        $this->create('site', 'S1')->assertCreated();
        $this->create('site', 's1')->assertStatus(422)->assertJsonValidationErrors(['code'], 'error.details');

        $other = $this->inTenant($this->tenant, fn () => Organization::factory()->create());
        $this->create('site', 'S1', null, $other->id)->assertCreated();
    }

    public function test_moving_a_unit_moves_its_whole_subtree(): void
    {
        $site1 = $this->create('site', 'S1')->json('data.id');
        $site2 = $this->create('site', 'S2')->json('data.id');
        $plant = $this->create('plant', 'P1', $site1)->json('data.id');
        $dept = $this->create('department', 'D1', $plant)->json('data.id');
        $area = $this->create('area', 'A1', $dept)->json('data.id');

        $this->patchJson("/api/v1/org-units/{$plant}", ['parent_id' => $site2])->assertOk()->assertJsonPath('data.ancestor_ids', [$site2]);

        $this->getJson("/api/v1/org-units/{$area}")->assertJsonPath('data.ancestor_ids', [$site2, $plant, $dept])->assertJsonPath('data.depth', 3);
        $this->inTenant($this->tenant, fn () => $this->assertSame("/{$site2}/{$plant}/{$dept}/{$area}/", OrgUnit::query()->find($area)->path));

        // A plant may also be a root level.
        $this->patchJson("/api/v1/org-units/{$plant}", ['parent_id' => null])->assertOk()->assertJsonPath('data.depth', 0);
        $this->getJson("/api/v1/org-units/{$area}")->assertJsonPath('data.ancestor_ids', [$plant, $dept])->assertJsonPath('data.depth', 2);
    }

    public function test_cannot_move_a_unit_under_its_own_descendant(): void
    {
        $site = $this->create('site', 'S1')->json('data.id');
        $plant = $this->create('plant', 'P1', $site)->json('data.id');
        $building = $this->create('building', 'B1', $plant)->json('data.id');

        $this->patchJson("/api/v1/org-units/{$plant}", ['parent_id' => $building])->assertStatus(409)->assertJsonPath('error.code', 'hierarchy_cycle');
        $this->patchJson("/api/v1/org-units/{$plant}", ['parent_id' => $plant])->assertStatus(409);
    }

    public function test_changing_a_level_must_respect_existing_children(): void
    {
        $site = $this->create('site', 'S1')->json('data.id');
        $plant = $this->create('plant', 'P1', $site)->json('data.id');
        $this->create('department', 'D1', $plant);

        // A region cannot hold a department, so the plant cannot become a region.
        $this->patchJson("/api/v1/org-units/{$plant}", ['level_type_id' => $this->levels['building']])->assertOk();
        $this->patchJson("/api/v1/org-units/{$plant}", ['level_type_id' => $this->levels['line']])->assertStatus(409);
    }

    public function test_units_with_children_cannot_be_deleted(): void
    {
        $site = $this->create('site', 'S1')->json('data.id');
        $plant = $this->create('plant', 'P1', $site)->json('data.id');

        $this->deleteJson("/api/v1/org-units/{$site}")->assertStatus(409)->assertJsonPath('error.code', 'has_children');
        $this->deleteJson("/api/v1/org-units/{$plant}")->assertOk();
        $this->deleteJson("/api/v1/org-units/{$site}")->assertOk();
        $this->getJson("/api/v1/org-units/{$site}")->assertNotFound();
        // Soft-deleted codes may be reused.
        $this->create('site', 'S1')->assertCreated();
    }

    public function test_organization_cannot_move_and_unknown_custom_fields_are_rejected(): void
    {
        $site = $this->create('site', 'S1')->json('data.id');
        $other = $this->inTenant($this->tenant, fn () => Organization::factory()->create());

        $this->patchJson("/api/v1/org-units/{$site}", ['organization_id' => $other->id])->assertStatus(422)->assertJsonValidationErrors(['organization_id'], 'error.details');
        $this->patchJson("/api/v1/org-units/{$site}", ['custom_fields' => ['anything' => 'x']])->assertStatus(422);
    }

    public function test_list_filters_search_and_sort(): void
    {
        $site = $this->create('site', 'S1')->json('data.id');
        $this->create('plant', 'P1', $site);
        $this->create('plant', 'P2', $site);

        $this->getJson('/api/v1/org-units?filter[parent_id]=root')->assertJsonCount(1, 'data');
        $this->getJson("/api/v1/org-units?filter[parent_id]={$site}&sort=-code")->assertJsonPath('data.0.code', 'P2');
        $this->getJson('/api/v1/org-units?q=p1')->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/org-units?sort=password')->assertStatus(422);
        $this->getJson('/api/v1/org-units?per_page=1')->assertJsonPath('meta.total', 3)->assertJsonPath('meta.last_page', 3);
    }

    public function test_level_types_are_configurable(): void
    {
        $this->postJson('/api/v1/org-level-types', [
            'code' => 'mill', 'name' => 'Mill', 'plural_name' => 'Mills', 'allowed_parent_codes' => ['site'],
        ])->assertCreated();
        $this->postJson('/api/v1/org-level-types', ['code' => 'machine', 'name' => 'Machine', 'plural_name' => 'Machines', 'allowed_parent_codes' => ['nope']])
            ->assertStatus(409)->assertJsonPath('error.code', 'unknown_parent_level');

        $this->levels = $this->inTenant($this->tenant, fn () => OrgLevelType::query()->pluck('id', 'code')->all());
        $site = $this->create('site', 'S1')->json('data.id');
        $mill = $this->create('mill', 'M1', $site)->assertCreated()->assertJsonPath('data.level.name', 'Mill')->json('data.id');

        $this->deleteJson("/api/v1/org-level-types/{$this->levels['mill']}")->assertStatus(409)->assertJsonPath('error.code', 'level_in_use');
        $this->patchJson("/api/v1/org-level-types/{$this->levels['mill']}", ['code' => 'other'])->assertStatus(422);
        $this->patchJson("/api/v1/org-level-types/{$this->levels['mill']}", ['name' => 'Paper Mill'])->assertOk();
        $this->getJson("/api/v1/org-units/{$mill}")->assertJsonPath('data.level.name', 'Paper Mill');

        // Deleting an unused level removes it from other levels' parent lists.
        $this->deleteJson("/api/v1/org-level-types/{$this->levels['region']}")->assertOk();
        $site = collect($this->getJson('/api/v1/org-level-types')->json('data'))->firstWhere('code', 'site');
        $this->assertNotContains('region', $site['allowed_parent_codes']);
    }

    public function test_organizations_with_units_cannot_be_deleted_but_can_be_archived(): void
    {
        $this->create('site', 'S1');

        $this->deleteJson("/api/v1/organizations/{$this->org->id}")->assertStatus(409)->assertJsonPath('error.code', 'has_org_units');
        $this->patchJson("/api/v1/organizations/{$this->org->id}", ['status' => 'archived'])->assertOk()->assertJsonPath('data.status', 'archived');
        $this->getJson('/api/v1/organizations?filter[status]=archived')->assertJsonCount(1, 'data');
    }
}
