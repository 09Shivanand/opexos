<?php

namespace Tests\Feature\Acceptance;

use App\Modules\Configuration\Actions\ApplyIndustryTemplate;
use App\Modules\Configuration\Services\TemplateRegistry;
use App\Modules\Identity\Models\User;
use App\Modules\Process\Models\ProcessNode;
use App\Modules\Reporting\Models\ReportRun;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BuildsStudies;
use Tests\TestCase;

/**
 * Hardening §12.1 — MVP acceptance. Three workspaces, three industry templates, and the
 * IDENTICAL sequence of API calls made by the people who would make them:
 *
 *   customer → site → template → process import → project → study (team of five)
 *   → two observers capturing the same cycles at the same time → analysis → KPIs
 *   → finding with evidence, approved by someone else → AI recommendations (offline
 *   provider) → human review → approval → action → reports (PDF, XLSX, CSV)
 *   → the customer viewer reads the results.
 *
 * Every status code is recorded; the three traces must be identical. Industry wording comes
 * from configuration only: the engine never branches on the industry (see the architecture
 * test below and scripts/check-industry-neutrality.sh).
 */
class IndustryNeutralityTest extends TestCase
{
    use BuildsStudies;

    private const INDUSTRIES = [
        'chemical' => 'chem.filtration.change',
        'pulp_paper' => 'pp.pm.reel_change',
        'automotive' => 'auto.assembly.door',
    ];

    /** @var list<string> */
    private array $trace = [];

    private function step(string $label, TestResponse $r, int $expect): TestResponse
    {
        $this->trace[] = "{$label}:{$r->status()}";
        $r->assertStatus($expect);

        return $r;
    }

    public function test_one_engine_identical_flow_for_three_industries(): void
    {
        Storage::fake('local');
        $traces = [];
        $labels = [];
        foreach (self::INDUSTRIES as $template => $library) {
            $this->trace = [];
            $labels[$template] = $this->runFlow($template, $library);
            $traces[$template] = $this->trace;
        }

        $this->assertSame($traces['chemical'], $traces['pulp_paper'], 'paper & pulp ran the same sequence with the same outcomes as chemical');
        $this->assertSame($traces['chemical'], $traces['automotive'], 'automotive ran the same sequence with the same outcomes as chemical');
        $this->assertGreaterThan(30, count($traces['chemical']));

        // Same engine, different words: labels differ only because the templates differ.
        $this->assertCount(3, array_unique(array_map(fn ($l) => $l['process'], $labels)), 'each industry names its own process');
    }

    /** @return array{process: string} */
    private function runFlow(string $template, string $library): array
    {
        [$tenant, $admin] = $this->makeTenant('acc-'.str_replace('_', '-', $template));
        $people = [
            'pm' => $this->makeUser($tenant, 'project_manager'),
            'consultant' => $this->makeUser($tenant, 'consultant'),
            'obs1' => $this->makeUser($tenant, 'observer'),
            'obs2' => $this->makeUser($tenant, 'observer'),
            'viewer' => $this->makeUser($tenant, 'customer_viewer'),
        ];

        // Customer, site, template, processes — the administrator.
        $this->actingAsUser($admin);
        $org = $this->step('organization', $this->postJson('/api/v1/organizations', ['code' => 'CUST', 'name' => 'Customer Ltd']), 201)->json('data.id');
        $level = collect($this->getJson('/api/v1/org-level-types')->json('data'))->firstWhere('allows_root', true)['id'];
        $site = $this->step('site', $this->postJson('/api/v1/org-units', ['organization_id' => $org, 'level_type_id' => $level, 'code' => 'SITE-1', 'name' => 'Main site']), 201)->json('data.id');
        $version = $this->context()->runAsPlatform(fn () => app(TemplateRegistry::class)->ensurePublished($template));
        $this->step('apply_template', $this->postJson('/api/v1/templates/apply', ['version_id' => $version->id, 'organization_id' => $org,
            'sections' => array_values(array_diff(ApplyIndustryTemplate::SECTIONS, ['org_levels']))]), 200);
        $this->step('import_processes', $this->postJson('/api/v1/process-library/import', ['version_id' => $version->id, 'organization_id' => $org, 'node_keys' => [$library]]), 200);
        [$root, $elements] = $this->inTenant($tenant, function () use ($org) {
            $root = ProcessNode::query()->where('organization_id', $org)->whereHas('children')->whereDoesntHave('children.children')->orderBy('created_at')->firstOrFail();

            return [$root, ProcessNode::query()->where('parent_id', $root->id)->orderBy('sort_order')->get()->values()];
        });
        $op1 = $this->step('operator', $this->postJson('/api/v1/operators', ['organization_id' => $org, 'code' => 'OP-1']), 201)->json('data.id');
        $op2 = $this->step('operator', $this->postJson('/api/v1/operators', ['organization_id' => $org, 'code' => 'OP-2']), 201)->json('data.id');

        // Project and study — the project manager.
        $this->actingAsUser($people['pm']);
        $project = $this->step('project', $this->postJson('/api/v1/projects', ['organization_id' => $org, 'code' => 'P-1', 'name' => 'Improvement programme',
            'primary_org_unit_id' => $site, 'manager_id' => $people['pm']->id, 'starts_on' => '2026-09-01', 'ends_on' => '2026-12-31']), 201)->json('data.id');
        $this->step('project_active', $this->postJson("/api/v1/projects/{$project}/transition", ['status' => 'active']), 200);
        $study = $this->step('study', $this->postJson('/api/v1/studies', [
            'project_id' => $project, 'code' => 'S-1', 'name' => 'Element study', 'method' => 'TIME_AND_MOTION', 'org_unit_id' => $site, 'process_node_id' => $root->id,
            'starts_on' => '2026-09-14', 'ends_on' => '2026-10-15', 'planned_observation_count' => 6 * $elements->count(),
            'settings' => ['rating_method' => 'per_observation', 'allowance_method' => 'percent', 'allowance_percent' => 10],
            'members' => [
                ['user_id' => $people['pm']->id, 'role' => 'project_manager'], ['user_id' => $people['consultant']->id, 'role' => 'lead'],
                ['user_id' => $people['obs1']->id, 'role' => 'observer'], ['user_id' => $people['obs2']->id, 'role' => 'observer'],
                ['user_id' => $people['viewer']->id, 'role' => 'customer_representative'],
            ],
        ]), 201)->json('data.id');
        foreach (['planned', 'scheduled', 'in_progress'] as $status) {
            $this->step("study_{$status}", $this->postJson("/api/v1/studies/{$study}/transition", ['status' => $status]), 200);
        }

        // Two observers capture the same cycles at the same time.
        $t0 = CarbonImmutable::parse('2026-09-15 07:00:00', 'UTC');
        foreach ([['obs1', $op1, 0], ['obs2', $op2, 3]] as [$who, $op, $offset]) {
            $items = [];
            for ($c = 0; $c < 3; $c++) {
                $t = $t0->addMinutes(20 * $c);
                foreach ($elements as $i => $node) {
                    $sec = 30 + 8 * $i + $offset + $c;
                    $items[] = ['client_uuid' => (string) Str::uuid(), 'process_node_id' => $node->id, 'operator_id' => $op, 'started_at' => $t->toIso8601String(),
                        'ended_at' => $t->addSeconds($sec)->toIso8601String(), 'duration_ms' => $sec * 1000, 'performance_rating' => 100, 'submit' => true];
                    $t = $t->addSeconds($sec + 2);
                }
            }
            $r = $this->step("capture_{$who}", $this->actingAsUser($people[$who])->postJson("/api/v1/studies/{$study}/observations/batch", ['items' => $items]), 200);
            $this->assertSame(['created' => count($items)], $r->json('meta.summary'));
        }

        // Analysis and KPIs — the consultant.
        $this->actingAsUser($people['consultant']);
        foreach (['data_collection_complete', 'analysis'] as $status) {
            $this->step("study_{$status}", $this->postJson("/api/v1/studies/{$study}/transition", ['status' => $status]), 200);
        }
        $time = $this->step('analysis_time', $this->getJson("/api/v1/studies/{$study}/analysis/time"), 200)->json('data');
        $this->assertSame(6 * $elements->count(), $time['observation_count']);
        $cycle = $this->step('analysis_cycle', $this->getJson("/api/v1/studies/{$study}/analysis/cycle"), 200)->json('data');
        $this->assertSame(6, $cycle['cycles_complete'], 'three cycles from each observer');
        $kpis = $this->step('kpis', $this->getJson("/api/v1/studies/{$study}/kpis"), 200)->json('data');
        $this->assertNotEmpty($kpis);

        // Finding with evidence, approved by someone else.
        $classValue = fn (string $scheme, string $code) => $this->classValue($tenant, $scheme, $code)['value_id'];
        $element = $time['elements'][0]['element']['code'];
        $finding = $this->step('finding', $this->postJson('/api/v1/findings', [
            'study_id' => $study, 'title' => 'First element dominates the cycle', 'description' => 'The first element takes the largest share of observed time in every cycle.',
            'category_value_id' => $classValue('finding_category', 'productivity'), 'severity_value_id' => $classValue('severity', 'medium'),
            'confidence' => 'medium', 'root_cause_status' => 'hypothesis',
            'evidence' => [['type' => 'metric', 'metric_key' => "time:elements[{$element}].stats.mean_s"]],
        ]), 201)->json('data.id');
        $this->step('finding_submit', $this->postJson("/api/v1/findings/{$finding}/submit"), 200);
        $this->step('finding_self_approve', $this->postJson("/api/v1/findings/{$finding}/review", ['decision' => 'approve']), 409);
        $this->step('finding_approve', $this->actingAsUser($people['pm'])->postJson("/api/v1/findings/{$finding}/review", ['decision' => 'approve']), 200);

        // AI suggests, a person decides.
        $this->actingAsUser($admin)->patchJson('/api/v1/workspace/ai', ['enabled' => true])->assertOk();
        $this->actingAsUser($people['consultant']);
        $ai = $this->step('ai_recommendations', $this->postJson("/api/v1/findings/{$finding}/ai/recommendations"), 202)->json('data');
        $this->assertSame('succeeded', $ai['status']);
        $rec = $ai['applied']['recommendation_ids'][0];
        $this->step('ai_unreviewed_approve', $this->actingAsUser($people['pm'])->postJson("/api/v1/recommendations/{$rec}/approve", ['decision' => 'approve']), 403);
        $this->step('ai_accept', $this->actingAsUser($people['consultant'])->postJson("/api/v1/recommendations/{$rec}/review", ['decision' => 'accept']), 200);
        $this->step('recommendation_approve', $this->actingAsUser($people['pm'])->postJson("/api/v1/recommendations/{$rec}/approve", ['decision' => 'approve']), 200);
        $this->step('action', $this->postJson("/api/v1/recommendations/{$rec}/actions", ['title' => 'Trial the improvement', 'owner_id' => $people['consultant']->id, 'due_on' => '2026-11-15']), 201);

        // Reports in every format.
        $this->actingAsUser($people['consultant']);
        foreach (['pdf', 'xlsx', 'csv'] as $format) {
            $run = $this->step("report_{$format}", $this->postJson("/api/v1/studies/{$study}/reports", ['format' => $format]), 202)->json('data.id');
            $this->assertSame('done', $this->inTenant($tenant, fn () => ReportRun::query()->findOrFail($run)->status), "{$format} report");
        }

        // The customer sees results only once the study is in review.
        $this->step('viewer_before_review', $this->actingAsUser($people['viewer'])->getJson("/api/v1/studies/{$study}/analysis/time"), 403);
        $this->step('study_review', $this->actingAsUser($people['consultant'])->postJson("/api/v1/studies/{$study}/transition", ['status' => 'review']), 200);
        $this->actingAsUser($people['viewer']);
        $this->step('viewer_analysis', $this->getJson("/api/v1/studies/{$study}/analysis/time"), 200);
        $this->step('viewer_findings', $this->getJson('/api/v1/findings'), 200);
        $this->step('viewer_dashboard', $this->getJson('/api/v1/dashboards/executive'), 200);
        $this->step('viewer_cannot_capture', $this->postJson("/api/v1/studies/{$study}/observations/batch", ['items' => [['client_uuid' => (string) Str::uuid()]]]), 403);

        return ['process' => $root->name];
    }

    /**
     * Architecture: no industry template code is referenced by engine code. Industries live in
     * resources/templates and configuration; only the template engine reads them by code.
     */
    public function test_engine_code_never_branches_on_an_industry(): void
    {
        $codes = array_map('basename', glob(base_path('resources/templates/*'), GLOB_ONLYDIR));
        $codes = array_values(array_diff($codes, ['generic']));
        $this->assertContains('chemical', $codes);
        $allowed = ['app/Modules/Configuration/'];   // the template engine itself

        $offenders = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path('app')));
        foreach ($it as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $rel = str_replace(base_path().'/', '', $file->getPathname());
            if (collect($allowed)->contains(fn ($a) => str_starts_with($rel, $a))) {
                continue;
            }
            $src = file_get_contents($file->getPathname());
            foreach ($codes as $code) {
                if (preg_match("/['\"]".preg_quote($code, '/')."['\"]/", $src)) {
                    $offenders[] = "{$rel} mentions '{$code}'";
                }
            }
        }
        $this->assertSame([], $offenders, 'industry codes belong in templates and configuration, not in engine code');
    }
}
