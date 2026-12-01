<?php

namespace Tests\Feature\Tenancy;

use App\Modules\Identity\Models\User;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Settings\WorkspaceSettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsStudies;
use Tests\TestCase;

/**
 * Isolation across every tenant-owned table and every product endpoint: tenant B runs the
 * whole flow (study → observations → analysis → KPIs → finding → recommendation → action →
 * report → AI); tenant A can neither list, read nor change any of it, and the database
 * itself refuses to show it.
 */
class FullIsolationTest extends TestCase
{
    use BuildsStudies;

    public function test_every_tenant_table_has_forced_row_level_security_and_a_policy(): void
    {
        $tables = collect(DB::select("select table_name from information_schema.columns where table_schema = 'public' and column_name = 'tenant_id' and table_name not in ('personal_access_tokens')"))->pluck('table_name');
        $this->assertGreaterThan(40, $tables->count());
        foreach ($tables as $t) {
            $c = DB::selectOne('select relrowsecurity, relforcerowsecurity from pg_class where relname = ?', [$t]);
            $this->assertTrue((bool) $c->relrowsecurity, "{$t}: RLS not enabled");
            $this->assertTrue((bool) $c->relforcerowsecurity, "{$t}: RLS not forced");
            $policies = DB::select('select policyname, permissive, qual, with_check from pg_policies where tablename = ?', [$t]);
            $this->assertNotEmpty($policies, "{$t}: no policy");
            // Every policy must bind reads AND writes to the session's tenant: a permissive
            // `USING (true)` added by a later migration would otherwise open the table.
            foreach ($policies as $p) {
                $this->assertStringContainsString("current_setting('app.tenant_id'", $p->qual, "{$t}.{$p->policyname}: USING is not tenant-bound");
                $this->assertStringContainsString("current_setting('app.tenant_id'", $p->with_check ?? $p->qual, "{$t}.{$p->policyname}: WITH CHECK is not tenant-bound");
            }
        }
    }

    public function test_tenant_a_cannot_reach_any_of_tenant_bs_product_data(): void
    {
        Storage::fake('local');
        [$a, $adminA] = $this->makeTenant('alpha');
        [$b, $adminB] = $this->makeTenant('beta');
        $ids = $this->runFlow($b, $adminB);

        // The database refuses to show B's rows inside A's context, table by table.
        // personal_access_tokens is the one documented exception: a token is looked up before
        // the tenant is known, and it carries its tenant_id for BindTenantFromToken to check.
        $tables = collect(DB::select("select table_name from information_schema.columns where table_schema = 'public' and column_name = 'tenant_id' and table_name <> 'personal_access_tokens'"))->pluck('table_name');
        $nonEmpty = 0;
        foreach ($tables as $t) {
            $inB = $this->inTenant($b, fn () => DB::table($t)->count());
            $leak = $this->inTenant($a, fn () => DB::table($t)->where('tenant_id', $b->id)->count());
            $this->assertSame(0, $leak, "{$t}: tenant B rows visible in tenant A");
            $nonEmpty += $inB > 0 ? 1 : 0;
        }
        $this->assertGreaterThan(30, $nonEmpty, 'the scenario must populate most tables so isolation is actually exercised');

        // The API, as tenant A's administrator.
        $this->actingAsUser($adminA);
        foreach (['projects', 'studies', 'findings', 'recommendations', 'actions', 'process-nodes', 'kpi-definitions', 'locations', 'process-maps'] as $list) {
            $listed = collect($this->getJson("/api/v1/{$list}?per_page=100")->assertOk()->json('data'))->pluck('id');
            foreach ($ids as $id) {
                $this->assertNotContains($id, $listed, "{$list} leaked a tenant B id");
            }
        }
        $s = $ids['study'];
        foreach ([
            "studies/{$s}", "studies/{$s}/observations", "studies/{$s}/progress", "studies/{$s}/analysis/time", "studies/{$s}/kpis", "studies/{$s}/patterns",
            "studies/{$s}/reports", "studies/{$s}/narratives", "studies/{$s}/ai-suggestions", "dashboards/studies/{$s}", "dashboards/projects/{$ids['project']}",
            "projects/{$ids['project']}", "projects/{$ids['project']}/kpis", "findings/{$ids['finding']}", "recommendations/{$ids['recommendation']}",
            "actions/{$ids['action']}", "observations/{$ids['observation']}", "report-runs/{$ids['report_run']}", "report-runs/{$ids['report_run']}/download",
            "process-nodes/{$ids['process_node']}/standard-times", "ai/interactions/{$ids['ai_interaction']}",
            "locations/{$ids['location']}", "process-maps/{$ids['process_map']}", "studies/{$s}/process-map", "findings/{$ids['approved_finding']}/opportunities",
            "actions/{$ids['action']}/comments", "dashboards/sites/{$ids['site']}", "studies/{$s}/analysis/bottleneck",
        ] as $path) {
            $this->assertContains($this->getJson("/api/v1/{$path}")->status(), [403, 404], "GET {$path} must not succeed across tenants");
        }
        foreach ([
            ["post", "observations/{$ids['observation']}/void", ['reason' => 'x x x']],
            ["post", "findings/{$ids['finding']}/review", ['decision' => 'approve']],
            ["post", "recommendations/{$ids['recommendation']}/approve", ['decision' => 'approve']],
            ["post", "actions/{$ids['action']}/transition", ['status' => 'done']],
            ["post", "studies/{$s}/reports", ['template' => 'study_report', 'format' => 'pdf']],
            ["post", "studies/{$s}/ai/patterns", []],
            ["patch", "kpi-definitions/{$ids['kpi_definition']}", ['target' => 1]],
            ["delete", "findings/{$ids['finding']}", []],
            ["patch", "locations/{$ids['location']}", ['name' => 'Hijacked']],
            ["put", "process-maps/{$ids['process_map']}", ['lanes' => [], 'steps' => [['key' => 'a', 'type' => 'start', 'name' => 'a'], ['key' => 'b', 'type' => 'end', 'name' => 'b']], 'flows' => [['from' => 'a', 'to' => 'b']]]],
            ["patch", "opportunities/{$ids['opportunity']}", ['status' => 'withdrawn']],
            ["post", "actions/{$ids['action']}/comments", ['body' => 'cross-tenant']],
            ["post", "findings/{$ids['approved_finding']}/opportunities", ['title' => 'x', 'method' => 'custom', 'inputs' => ['value' => 1], 'basis' => 'b']],
        ] as [$method, $path, $body]) {
            $this->assertContains($this->json(strtoupper($method), "/api/v1/{$path}", $body)->status(), [403, 404, 422], "{$method} {$path} must not succeed across tenants");
        }

        // Nothing of B changed.
        $this->inTenant($b, function () use ($ids) {
            $this->assertSame('submitted', DB::table('observations')->where('id', $ids['observation'])->value('status'));
            $this->assertSame('in_review', DB::table('findings')->where('id', $ids['finding'])->value('status'));
        });
    }

    /** @return array<string, string> */
    private function runFlow(Tenant $tenant, User $admin): array
    {
        $s = $this->industryStudy($tenant, $admin, 'pulp_paper', 'pp.pm.reel_change', 'time_motion');
        $study = $s['study'];
        $pm = $this->makeUser($tenant, 'project_manager');
        $this->addStudyMember($tenant, $study, $admin, 'lead');
        $wait = $this->classValue($tenant, 'motion', 'wait');
        $t = CarbonImmutable::parse('2026-09-10 06:00:00', 'UTC');
        $first = null;
        for ($c = 1; $c <= 6; $c++) {
            foreach (['RC-01' => 60, 'RC-02' => 90] as $code => $sec) {
                $o = $this->observe($tenant, $study, $admin, $s['nodes'][$code], $sec + $c, $t, $code === 'RC-02' && $c < 3 ? ['classifications' => [$wait]] : ($c === 6 ? ['notes' => 'waiting for crane'] : []));
                $first ??= $o->id;
                $t = $t->addSeconds($sec + $c);
            }
        }
        $this->inTenant($tenant, fn () => app(WorkspaceSettings::class)->update('ai', ['enabled' => true]));
        $this->actingAsUser($admin);
        $this->getJson("/api/v1/studies/{$study->id}/kpis")->assertOk();
        $this->getJson("/api/v1/projects/{$study->project_id}/kpis")->assertOk();
        $this->postJson("/api/v1/process-nodes/{$s['nodes']['RC-01']->id}/standard-times", ['method' => 'time_study', 'study_id' => $study->id])->assertCreated();
        $this->postJson("/api/v1/studies/{$study->id}/ai/classifications")->assertStatus(202);
        $this->postJson("/api/v1/studies/{$study->id}/ai/patterns")->assertStatus(202);
        $this->postJson("/api/v1/studies/{$study->id}/ai/narratives", ['sections' => ['executive_summary']])->assertStatus(202);

        $f1 = $this->postJson('/api/v1/findings', ['study_id' => $study->id, 'title' => 'Approved', 'description' => 'd', 'evidence' => [['type' => 'observation', 'reference_id' => $first]]])->json('data.id');
        $this->postJson("/api/v1/findings/{$f1}/submit")->assertOk();
        $this->actingAsUser($pm)->postJson("/api/v1/findings/{$f1}/review", ['decision' => 'approve'])->assertOk();
        $rec = $this->postJson("/api/v1/findings/{$f1}/recommendations", ['title' => 'Rec', 'rationale' => 'r'])->json('data.id');
        $this->actingAsUser($admin)->postJson("/api/v1/recommendations/{$rec}/approve", ['decision' => 'approve'])->assertOk();
        $action = $this->postJson("/api/v1/recommendations/{$rec}/actions", ['title' => 'Do it', 'owner_name' => 'Client lead'])->json('data.id');
        $f2 = $this->postJson('/api/v1/findings', ['study_id' => $study->id, 'title' => 'Pending', 'description' => 'd', 'evidence' => [['type' => 'metric', 'metric_key' => 'cycle:stats.mean_s']]])->json('data.id');
        $this->postJson("/api/v1/findings/{$f2}/submit")->assertOk();
        $run = $this->postJson("/api/v1/studies/{$study->id}/reports", ['template' => 'kpi_report', 'format' => 'csv'])->json('data.id');
        $location = $this->postJson('/api/v1/locations', ['organization_id' => $s['org']->id, 'code' => 'LOC-1', 'name' => 'Reel area'])->assertCreated()->json('data.id');
        $map = $this->postJson('/api/v1/process-maps', ['organization_id' => $s['org']->id, 'name' => 'Reference map'])->assertCreated()->json('data.id');
        $opp = $this->postJson("/api/v1/findings/{$f1}/opportunities", ['title' => 'Crane window', 'method' => 'time', 'inputs' => ['time_saved_s' => 30, 'occurrences_per_year' => 3000]])->assertCreated()->json('data.id');
        $this->postJson("/api/v1/actions/{$action}/comments", ['body' => 'Started'])->assertCreated();

        return $this->inTenant($tenant, fn () => [
            'study' => $study->id, 'project' => $study->project_id, 'finding' => $f2, 'recommendation' => $rec, 'action' => $action,
            'observation' => DB::table('observations')->where('status', 'submitted')->value('id'), 'report_run' => $run,
            'process_node' => $s['nodes']['RC-01']->id, 'kpi_definition' => DB::table('kpi_definitions')->value('id'),
            'ai_interaction' => DB::table('ai_interactions')->value('id'),
            'location' => $location, 'process_map' => $map, 'opportunity' => $opp, 'approved_finding' => $f1, 'site' => $s['site']->id,
        ]);
    }
}
