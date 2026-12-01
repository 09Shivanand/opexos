<?php

namespace Tests\Feature\Operations;

use App\Modules\Organization\Actions\CreateOrgUnit;
use App\Modules\Organization\Models\Organization;
use App\Modules\Organization\Models\OrgLevelType;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ImportTest extends TestCase
{
    public function test_dry_run_reports_row_errors_then_commit_is_idempotent(): void
    {
        Storage::fake('local');
        [$tenant, $admin] = $this->makeTenant('acme');
        $org = $this->inTenant($tenant, function () {
            $org = Organization::factory()->create();
            app(CreateOrgUnit::class)->handle(['organization_id' => $org->id, 'level_type_id' => OrgLevelType::query()->where('code', 'site')->value('id'), 'code' => 'S1', 'name' => 'Site']);

            return $org;
        });
        $this->actingAsUser($admin);

        $csv = "code,name,org_unit_code,manufacturer,active\nEQ-1,Winder,S1,Valmet,yes\nEQ-2,Crane,NOPE,,yes\nEQ-1,Dup,,,yes\n,Missing code,,,yes\nEQ-3,Press,s1,,no\n";
        $import = $this->post('/api/v1/imports', [
            'organization_id' => $org->id, 'entity' => 'equipment',
            'file' => UploadedFile::fake()->createWithContent('equipment.csv', $csv),
        ], ['Accept' => 'application/json'])->assertCreated()->json('data');

        $result = $this->getJson("/api/v1/imports/{$import['id']}")->assertOk()->json('data');
        $this->assertSame('validated', $result['status']);
        $this->assertSame(5, $result['rows_total']);
        $this->assertSame(2, $result['rows_valid']);
        $this->assertSame(2, $result['rows_created']);
        $this->assertSame(3, $result['error_count']);
        $this->assertSame([3, 4, 5], array_column($result['errors'], 'row'));

        $errorsCsv = $this->get("/api/v1/imports/{$import['id']}/errors.csv")->assertOk();
        $this->assertStringContainsString('No org unit with code', $errorsCsv->getContent());

        $this->getJson('/api/v1/equipment')->assertJsonCount(0, 'data');
        $this->postJson("/api/v1/imports/{$import['id']}/commit")->assertOk();
        $this->getJson('/api/v1/equipment?sort=code')->assertJsonCount(2, 'data')->assertJsonPath('data.1.active', false);
        $this->postJson("/api/v1/imports/{$import['id']}/commit")->assertStatus(409);

        // Same file again: updates, never duplicates.
        $again = $this->post('/api/v1/imports', ['organization_id' => $org->id, 'entity' => 'equipment', 'file' => UploadedFile::fake()->createWithContent('equipment.csv', $csv)], ['Accept' => 'application/json'])->json('data.id');
        $this->getJson("/api/v1/imports/{$again}")->assertJsonPath('data.rows_updated', 2)->assertJsonPath('data.rows_created', 0);
        $this->postJson("/api/v1/imports/{$again}/commit")->assertOk();
        $this->getJson('/api/v1/equipment')->assertJsonCount(2, 'data');
    }

    public function test_bad_headers_and_non_csv_files_are_rejected(): void
    {
        Storage::fake('local');
        [$tenant, $admin] = $this->makeTenant('acme');
        $org = $this->inTenant($tenant, fn () => Organization::factory()->create());
        $this->actingAsUser($admin);

        $id = $this->post('/api/v1/imports', ['organization_id' => $org->id, 'entity' => 'operators', 'file' => UploadedFile::fake()->createWithContent('ops.csv', "id,colour\n1,red\n")], ['Accept' => 'application/json'])->json('data.id');
        $errors = $this->getJson("/api/v1/imports/{$id}")->json('data.errors');
        $this->assertStringContainsString('Required column “code” is missing', $errors[0]['message']);
        $this->postJson("/api/v1/imports/{$id}/commit")->assertStatus(409)->assertJsonPath('error.code', 'import_empty');

        $this->post('/api/v1/imports', ['organization_id' => $org->id, 'entity' => 'operators', 'file' => UploadedFile::fake()->createWithContent('ops.exe', 'MZ')], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors(['file'], 'error.details');
    }
}
