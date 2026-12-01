<?php

namespace Tests\Feature\Tenancy;

use App\Modules\Identity\Models\User;
use App\Modules\Operations\Models\Operator;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsStudies;
use Tests\TestCase;
use ZipArchive;

/**
 * Retention, workspace export and workspace deletion (docs/security/data-protection.md).
 */
class DataProtectionTest extends TestCase
{
    use BuildsStudies;

    private Tenant $tenant;

    private User $admin;

    private array $ctx;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        [$this->tenant, $this->admin] = $this->makeTenant('acme');
        $this->ctx = $this->industryStudy($this->tenant, $this->admin, 'chemical', 'chem.filtration.change', 'time_motion');
        $node = collect($this->ctx['nodes'])->first(fn ($n) => $n->parent_id === $this->ctx['study']->process_node_id);
        $t = CarbonImmutable::parse('2026-09-01 06:00', 'UTC');
        for ($i = 0; $i < 6; $i++) {
            $this->observe($this->tenant, $this->ctx['study'], $this->admin, $node, 40 + $i, $t->addMinutes($i), ['notes' => "cycle {$i}"]);
        }
    }

    private function backdate(string $table, array $row, int $days): void
    {
        $this->inTenant($this->tenant, fn () => DB::table($table)->insert($row + ['id' => (string) Str::uuid7(), 'tenant_id' => $this->tenant->id, 'created_at' => now()->subDays($days)]));
    }

    public function test_retention_settings_are_bounded_and_audited(): void
    {
        $this->actingAsUser($this->admin);
        $this->patchJson('/api/v1/workspace/settings/retention', ['audit_log_days' => 30])->assertStatus(422);
        $this->patchJson('/api/v1/workspace/settings/retention', ['audit_log_days' => null])->assertStatus(422);
        $this->patchJson('/api/v1/workspace/settings/retention', ['ai_interaction_days' => 90])->assertStatus(422);
        $this->patchJson('/api/v1/workspace/settings/retention', ['audit_log_days' => 400, 'notification_days' => null, 'operator_name_days' => 60])
            ->assertOk()->assertJsonPath('data.audit_log_days', 400)->assertJsonPath('data.notification_days', null);
        $this->getJson('/api/v1/workspace/settings')->assertJsonPath('data.retention.operator_name_days', 60)
            ->assertJsonPath('data.limits.retention_minimums.audit_log_days', 365);

        $observer = $this->makeUser($this->tenant, 'observer');
        $this->actingAsUser($observer)->patchJson('/api/v1/workspace/settings/retention', ['audit_log_days' => 400])->assertForbidden();
    }

    public function test_retention_removes_what_is_due_and_nothing_else(): void
    {
        $this->backdate('audit_logs', ['event' => 'old.event'], 500);
        $this->backdate('audit_logs', ['event' => 'recent.event'], 100);
        $this->backdate('user_notifications', ['user_id' => $this->admin->id, 'type' => 'x', 'title' => 'Old'], 60);
        $this->backdate('user_notifications', ['user_id' => $this->admin->id, 'type' => 'x', 'title' => 'New'], 5);
        [$idle, $busy] = $this->inTenant($this->tenant, function () {
            $org = $this->ctx['org']->id;
            $idle = Operator::create(['organization_id' => $org, 'code' => 'OP-OLD', 'display_name' => 'Anita Rao']);
            $busy = Operator::create(['organization_id' => $org, 'code' => 'OP-NOW', 'display_name' => 'Ravi Shah']);
            DB::table('operators')->whereIn('id', [$idle->id, $busy->id])->update(['updated_at' => now()->subDays(90)]);

            return [$idle, $busy];
        });
        $node = collect($this->ctx['nodes'])->first(fn ($n) => $n->parent_id === $this->ctx['study']->process_node_id);
        $this->observe($this->tenant, $this->ctx['study'], $this->admin, $node, 50, CarbonImmutable::now()->subDays(3), ['operator_id' => $busy->id]);

        $this->actingAsUser($this->admin)->patchJson('/api/v1/workspace/settings/retention', ['audit_log_days' => 365, 'notification_days' => 30, 'operator_name_days' => 30])->assertOk();
        $this->assertSame(0, Artisan::call('opexos:apply-retention', ['--workspace' => 'acme']));

        $this->inTenant($this->tenant, function () use ($idle, $busy) {
            $this->assertFalse(DB::table('audit_logs')->where('event', 'old.event')->exists());
            $this->assertTrue(DB::table('audit_logs')->where('event', 'recent.event')->exists());
            $this->assertSame(['New'], DB::table('user_notifications')->pluck('title')->all());
            $this->assertNull(DB::table('operators')->where('id', $idle->id)->value('display_name'), 'not observed for the period: name removed, code kept');
            $this->assertSame('Ravi Shah', DB::table('operators')->where('id', $busy->id)->value('display_name'));
            $applied = DB::table('audit_logs')->where('event', 'workspace.retention_applied')->first();
            $this->assertSame(1, json_decode($applied->new_values, true)['audit_logs']);
        });
    }

    public function test_the_database_enforces_minimum_history_whatever_the_caller_asks(): void
    {
        $this->backdate('audit_logs', ['event' => 'ninety.days'], 90);
        $this->backdate('ai_interactions', ['capability' => 'patterns', 'subject_type' => 'study', 'subject_id' => $this->ctx['study']->id, 'provider' => 'fake', 'model' => 'f', 'prompt_version' => '1.0.0',
            'context_refs' => '[]', 'input_hash' => str_repeat('0', 64), 'output' => '{}', 'status' => 'succeeded'], 150);
        $this->inTenant($this->tenant, function () {
            $this->assertSame(0, (int) DB::selectOne("select opexos_purge_history('audit_logs', now()) as n")->n);
            $this->assertSame(0, (int) DB::selectOne("select opexos_purge_history('ai_interactions', now()) as n")->n);
            $this->expectExceptionMessage('retention is not available for observations');
            DB::selectOne("select opexos_purge_history('observations', now())");
        });
    }

    public function test_workspace_export_contains_the_workspace_and_no_secrets(): void
    {
        [$other, $otherAdmin] = $this->makeTenant('globex');
        $this->inTenant($other, fn () => DB::table('organizations')->insert(['id' => (string) Str::uuid7(), 'tenant_id' => $other->id, 'code' => 'GLX', 'name' => 'Globex secret customer', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]));

        $this->actingAsUser($this->admin);
        $id = $this->postJson('/api/v1/workspace/exports')->assertStatus(202)->json('data.id');
        $list = $this->getJson('/api/v1/workspace/exports')->assertOk()->json('data.0');
        $this->assertSame('done', $list['status']);
        $this->assertGreaterThan(0, $list['rows']);
        $this->getJson("/api/v1/workspace/exports/{$id}/download")->assertOk()->assertJsonStructure(['data' => ['url', 'name', 'size_bytes']]);

        $zipPath = $this->inTenant($this->tenant, function () use ($id) {
            $file = DB::table('files')->where('id', DB::table('workspace_exports')->where('id', $id)->value('file_id'))->first();
            $local = tempnam(sys_get_temp_dir(), 'zip');
            file_put_contents($local, Storage::disk($file->disk)->get($file->path));

            return $local;
        });
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($zipPath) === true);
        $manifest = json_decode($zip->getFromName('manifest.json'), true);
        $this->assertSame(6, $manifest['tables']['observations']);
        $this->assertArrayNotHasKey('personal_access_tokens', $manifest['tables']);
        $obs = array_filter(explode("\n", $zip->getFromName('data/observations.jsonl')));
        $this->assertCount(6, $obs);
        $this->assertStringContainsString('"notes":"cycle 0"', $obs[0]);
        $users = $zip->getFromName('data/users.jsonl');
        $this->assertStringContainsString($this->admin->email, $users);
        $this->assertStringNotContainsString('"password"', $users);
        $this->assertStringNotContainsString('Globex secret customer', $zip->getFromName('data/organizations.jsonl'), 'another workspace never leaks into an export');
        $this->assertNotFalse($zip->getFromName('README.txt'));
        $zip->close();

        $this->actingAsUser($otherAdmin)->getJson("/api/v1/workspace/exports/{$id}/download")->assertNotFound();
        $this->actingAsUser($this->makeUser($this->tenant, 'consultant'))->postJson('/api/v1/workspace/exports')->assertForbidden();
    }

    public function test_workspace_deletion_closes_at_once_and_purges_after_the_waiting_period(): void
    {
        [$other] = $this->makeTenant('globex');
        $root = $this->makePlatformAdmin();
        $this->inTenant($this->tenant, fn () => Storage::disk('local')->put("tenants/{$this->tenant->id}/attachment/a.txt", 'x'));
        $this->postJson('/api/v1/auth/login', ['email' => $this->admin->email, 'password' => self::PASSWORD, 'device_name' => 't'], ['X-Tenant' => 'acme'])->assertOk();

        $this->actingAsUser($root);
        $this->postJson("/api/v1/platform/tenants/{$this->tenant->id}/deletion", ['confirm_slug' => 'acme-typo', 'reason' => 'Contract ended'])->assertStatus(422);
        $res = $this->postJson("/api/v1/platform/tenants/{$this->tenant->id}/deletion", ['confirm_slug' => 'acme', 'reason' => 'Contract ended'])->assertStatus(202);
        $this->assertGreaterThan(now()->addDays(29), CarbonImmutable::parse($res->json('data.purge_after')));
        $this->assertSame(0, DB::table('personal_access_tokens')->where('tenant_id', $this->tenant->id)->count(), 'every session revoked');
        $this->postJson('/api/v1/auth/login', ['email' => $this->admin->email, 'password' => self::PASSWORD, 'device_name' => 't'], ['X-Tenant' => 'acme'])->assertStatus(422);
        $this->actingAsUser($root)->getJson('/api/v1/platform/tenants?q=acme')->assertJsonPath('data.0.status', 'pending_deletion');

        // Not due yet: the purge leaves it alone.
        $this->assertSame(0, Artisan::call('opexos:purge-deleted-workspaces'));
        $this->assertTrue(Tenant::withTrashed()->whereKey($this->tenant->id)->exists());

        // Cancel, then request again.
        $this->deleteJson("/api/v1/platform/tenants/{$this->tenant->id}/deletion")->assertOk()->assertJsonPath('data.status', 'suspended');
        $this->postJson("/api/v1/platform/tenants/{$this->tenant->id}/deletion", ['confirm_slug' => 'acme', 'reason' => 'Contract ended, confirmed'])->assertStatus(202);

        // The waiting period passes (the guard trigger is what normally prevents this edit).
        DB::statement('ALTER TABLE tenant_deletions DISABLE TRIGGER tenant_deletions_guard');
        DB::table('tenant_deletions')->whereNull('cancelled_at')->update(['purge_after' => now()->subMinute()]);
        DB::statement('ALTER TABLE tenant_deletions ENABLE TRIGGER tenant_deletions_guard');

        $this->assertSame(0, Artisan::call('opexos:purge-deleted-workspaces'), Artisan::output());
        $this->assertFalse(Tenant::withTrashed()->whereKey($this->tenant->id)->exists());
        $this->context()->setPlatform();
        DB::statement("select set_config('app.bypass_tenant', 'on', false)");
        foreach (DB::select("select table_name from information_schema.columns where table_schema = 'public' and column_name = 'tenant_id'") as $t) {
            $this->assertSame(0, DB::table($t->table_name)->where('tenant_id', $this->tenant->id)->count(), "{$t->table_name} still holds rows");
        }
        DB::statement("select set_config('app.bypass_tenant', 'off', false)");
        $this->context()->clear();
        $this->assertSame([], Storage::disk('local')->allFiles("tenants/{$this->tenant->id}"));

        $record = DB::table('tenant_deletions')->whereNotNull('purged_at')->first();
        $counts = json_decode($record->row_counts, true);
        $this->assertSame(6, $counts['observations']);
        $this->assertSame(1, $record->files_removed);
        $this->actingAsUser($root)->getJson('/api/v1/platform/workspace-deletions')->assertJsonPath('data.0.status', 'purged');
        $this->assertTrue(Tenant::query()->whereKey($other->id)->exists(), 'other workspaces untouched');
        $this->assertTrue($this->context()->runAsPlatform(fn () => DB::table('audit_logs')->whereNull('tenant_id')->where('event', 'platform.workspace_purged')->exists()));
    }
}
