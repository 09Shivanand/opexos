<?php

namespace Tests\Feature\Operations;

use App\Modules\Identity\Models\User;
use App\Modules\Organization\Actions\CreateOrgUnit;
use App\Modules\Organization\Models\Organization;
use App\Modules\Organization\Models\OrgLevelType;
use App\Modules\Tenancy\Models\Tenant;
use Tests\TestCase;

class OperationsTest extends TestCase
{
    private Tenant $tenant;

    private User $admin;

    private Organization $org;

    private string $siteId;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->tenant, $this->admin] = $this->makeTenant('acme');
        [$this->org, $this->siteId] = $this->inTenant($this->tenant, function () {
            $org = Organization::factory()->create();
            $site = app(CreateOrgUnit::class)->handle(['organization_id' => $org->id, 'level_type_id' => OrgLevelType::query()->where('code', 'site')->value('id'), 'code' => 'S1', 'name' => 'Site 1']);

            return [$org, $site->id];
        });
        $this->actingAsUser($this->admin);
    }

    public function test_equipment_crud_with_scoped_org_unit_and_unique_code(): void
    {
        $id = $this->postJson('/api/v1/equipment', ['organization_id' => $this->org->id, 'org_unit_id' => $this->siteId, 'code' => 'PM1-WIND', 'name' => 'Winder'])
            ->assertCreated()->assertJsonPath('data.org_unit.code', 'S1')->assertJsonPath('data.active', true)->json('data.id');

        $this->postJson('/api/v1/equipment', ['organization_id' => $this->org->id, 'code' => 'pm1-wind', 'name' => 'Dup'])
            ->assertStatus(422)->assertJsonValidationErrors(['code'], 'error.details');

        // An org unit of another customer cannot be referenced.
        $other = $this->inTenant($this->tenant, fn () => Organization::factory()->create());
        $this->postJson('/api/v1/equipment', ['organization_id' => $other->id, 'org_unit_id' => $this->siteId, 'code' => 'X', 'name' => 'X'])
            ->assertStatus(422)->assertJsonValidationErrors(['org_unit_id'], 'error.details');

        $this->patchJson("/api/v1/equipment/{$id}", ['active' => false, 'organization_id' => $other->id])->assertStatus(422);
        $this->patchJson("/api/v1/equipment/{$id}", ['active' => false])->assertOk()->assertJsonPath('data.active', false);
        $this->getJson('/api/v1/equipment?filter[active]=false')->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/equipment?q=wind')->assertJsonCount(1, 'data');
        $this->deleteJson("/api/v1/equipment/{$id}")->assertOk();
        $this->getJson("/api/v1/equipment/{$id}")->assertNotFound();
    }

    public function test_teams_shifts_and_operators(): void
    {
        $team = $this->postJson('/api/v1/teams', ['organization_id' => $this->org->id, 'code' => 'A', 'name' => 'Crew A', 'lead_user_id' => $this->admin->id])
            ->assertCreated()->assertJsonPath('data.lead.id', $this->admin->id)->json('data.id');
        $this->postJson('/api/v1/shifts', ['organization_id' => $this->org->id, 'code' => 'N', 'name' => 'Night', 'start_time' => '22:00', 'end_time' => '06:00'])
            ->assertCreated()->assertJsonPath('data.crosses_midnight', true)->assertJsonPath('data.time_zone', 'Asia/Kolkata');
        $this->postJson('/api/v1/shifts', ['organization_id' => $this->org->id, 'code' => 'D', 'name' => 'Day', 'start_time' => '06:00', 'end_time' => '14:00'])->assertCreated();
        $this->postJson('/api/v1/shifts', ['organization_id' => $this->org->id, 'code' => 'Z', 'name' => 'Zero', 'start_time' => '06:00', 'end_time' => '06:00'])->assertStatus(422);

        // 23:30 IST and 02:00 IST are the night shift; 07:00 IST is the day shift.
        $this->getJson("/api/v1/shifts/resolve?organization_id={$this->org->id}&at=2026-10-04T18:00:00Z")->assertJsonPath('data.code', 'N');
        $this->getJson("/api/v1/shifts/resolve?organization_id={$this->org->id}&at=2026-10-04T20:30:00Z")->assertJsonPath('data.code', 'N');
        $this->getJson("/api/v1/shifts/resolve?organization_id={$this->org->id}&at=2026-10-04T01:30:00Z")->assertJsonPath('data.code', 'D');
        $this->getJson("/api/v1/shifts/resolve?organization_id={$this->org->id}&at=2026-10-04T10:00:00Z")->assertJsonPath('data', null);

        $this->postJson('/api/v1/operators', ['organization_id' => $this->org->id, 'code' => 'OP-014', 'display_name' => 'Ravi K', 'team_id' => $team])
            ->assertCreated()->assertJsonPath('data.team.code', 'A')->assertJsonPath('data.display_name', 'Ravi K');
        $this->getJson("/api/v1/teams/{$team}")->assertOk();
        $this->getJson('/api/v1/teams')->assertJsonPath('data.0.operators_count', 1);
    }

    public function test_operator_names_are_hidden_from_non_managers_when_the_workspace_says_so(): void
    {
        $this->postJson('/api/v1/operators', ['organization_id' => $this->org->id, 'code' => 'OP-1', 'display_name' => 'Asha'])->assertCreated();
        $observer = $this->makeUser($this->tenant, 'observer');

        $this->actingAsUser($observer)->getJson('/api/v1/operators')->assertJsonPath('data.0.display_name', 'Asha');
        $this->actingAsUser($this->admin)->patchJson('/api/v1/workspace/settings/security', ['show_operator_names' => false])->assertOk();
        $this->actingAsUser($observer)->getJson('/api/v1/operators')->assertJsonPath('data.0.display_name', null)->assertJsonPath('data.0.code', 'OP-1');
        $this->getJson('/api/v1/operators?q=asha')->assertJsonCount(0, 'data');
        $this->actingAsUser($this->admin)->getJson('/api/v1/operators')->assertJsonPath('data.0.display_name', 'Asha');
    }

    public function test_batches_run_in_parallel_and_derive_duration(): void
    {
        foreach (['101', '102'] as $no) {
            $this->postJson('/api/v1/batches', [
                'organization_id' => $this->org->id, 'org_unit_id' => $this->siteId, 'batch_no' => "B-{$no}", 'product' => 'API-X',
                'started_at' => '2026-10-04T06:00:00Z', 'status' => 'in_progress',
            ])->assertCreated();
        }
        $this->getJson('/api/v1/batches?filter[status]=in_progress')->assertJsonCount(2, 'data');

        $id = $this->postJson('/api/v1/batches', ['organization_id' => $this->org->id, 'batch_no' => 'B-103', 'started_at' => '2026-10-04T06:00:00Z', 'ended_at' => '2026-10-04T08:30:00Z', 'status' => 'completed'])
            ->assertCreated()->assertJsonPath('data.duration_minutes', 150)->json('data.id');
        $this->patchJson("/api/v1/batches/{$id}", ['ended_at' => '2026-10-04T05:00:00Z', 'started_at' => '2026-10-04T06:00:00Z'])->assertStatus(422);
        $this->postJson('/api/v1/batches', ['organization_id' => $this->org->id, 'batch_no' => 'b-101'])->assertStatus(422);
    }

    public function test_organization_scoped_site_admin_only_manages_their_customer(): void
    {
        $other = $this->inTenant($this->tenant, fn () => Organization::factory()->create());
        $siteAdmin = $this->makeUser($this->tenant, 'site_admin', $this->org->id);
        $this->postJson('/api/v1/equipment', ['organization_id' => $other->id, 'code' => 'OTH', 'name' => 'Other'])->assertCreated();

        $this->actingAsUser($siteAdmin);
        $this->postJson('/api/v1/equipment', ['organization_id' => $this->org->id, 'code' => 'MINE', 'name' => 'Mine'])->assertCreated();
        $this->postJson('/api/v1/equipment', ['organization_id' => $other->id, 'code' => 'NOPE', 'name' => 'Nope'])->assertForbidden();
        $this->assertSame(['MINE'], collect($this->getJson('/api/v1/equipment')->json('data'))->pluck('code')->all());
    }

    public function test_observers_cannot_manage_master_data(): void
    {
        $observer = $this->makeUser($this->tenant, 'observer');
        $this->actingAsUser($observer);

        $this->getJson('/api/v1/equipment')->assertOk();
        $this->postJson('/api/v1/equipment', ['organization_id' => $this->org->id, 'code' => 'X', 'name' => 'X'])->assertForbidden();
        $this->postJson('/api/v1/batches', ['organization_id' => $this->org->id, 'batch_no' => 'X'])->assertForbidden();
        $this->getJson('/api/v1/imports')->assertForbidden();
    }
}
