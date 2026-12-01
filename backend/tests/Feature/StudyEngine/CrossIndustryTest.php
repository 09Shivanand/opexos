<?php

namespace Tests\Feature\StudyEngine;

use App\Support\Settings\WorkspaceSettings;
use App\Modules\Intelligence\Context\StudyContextBuilder;
use App\Modules\Intelligence\Models\AiInteraction;
use App\Modules\Process\Models\ProcessNode;
use App\Modules\Reporting\Models\ReportRun;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsStudies;
use Tests\TestCase;

/**
 * Acceptance: the same engine — no industry code — runs a study for five industries,
 * configured only by their templates (Phase 1 scenarios A–E).
 */
class CrossIndustryTest extends TestCase
{
    use BuildsStudies;

    /** @return array<string, array{string, string, bool}> template, library key, regulated */
    public static function industries(): array
    {
        return [
            'A chemical filtration' => ['chemical', 'chem.filtration.change', true],
            'B pharma compression' => ['pharma', 'osd.compression.setup', true],
            'C paper reel change' => ['pulp_paper', 'pp.pm.reel_change', false],
            'D automotive station' => ['automotive', 'auto.assembly.door', false],
            'E healthcare registration' => ['healthcare', 'hc.outpatient.registration', true],
        ];
    }

    #[DataProvider('industries')]
    public function test_same_engine_runs_every_industry(string $template, string $library, bool $regulated): void
    {
        Storage::fake('local');
        [$tenant, $admin] = $this->makeTenant('x-'.str_replace('_', '-', $template));
        $s = $this->industryStudy($tenant, $admin, $template, $library, 'time_motion', ['rating_method' => 'per_observation', 'allowance_method' => 'percent', 'allowance_percent' => 10]);
        $study = $s['study'];
        $this->addStudyMember($tenant, $study, $admin, 'lead');
        $leaves = array_values(array_filter($s['nodes'], fn (ProcessNode $n) => $n->id !== $study->process_node_id));
        $this->assertNotEmpty($leaves);

        $t = CarbonImmutable::parse('2026-09-10 07:00:00', 'UTC');
        for ($c = 1; $c <= 3; $c++) {
            foreach ($leaves as $i => $node) {
                $sec = 20 + 7 * $i + $c;
                $this->observe($tenant, $study, $admin, $node, $sec, $t, ['performance_rating' => 100]);
                $t = $t->addSeconds($sec);
            }
        }
        $this->actingAsUser($admin);

        $time = $this->getJson("/api/v1/studies/{$study->id}/analysis/time")->assertOk()->json('data');
        $this->assertSame(3 * count($leaves), $time['observation_count']);
        $first = $time['elements'][0];
        $this->assertEqualsWithDelta(($first['stats']['mean_s']) * 1.1, $first['standard_time']['standard_s'], 1e-3);
        $cycle = $this->getJson("/api/v1/studies/{$study->id}/analysis/cycle")->assertOk()->json('data');
        $this->assertSame(3, $cycle['cycles_complete']);

        $kpis = collect($this->getJson("/api/v1/studies/{$study->id}/kpis")->assertOk()->json('data'))->keyBy('definition.code');
        $this->assertTrue($kpis->has('avg_cycle_time') || $kpis->has('cycle_time'), 'a cycle-time KPI applies');
        $this->assertFalse($kpis->has('lead_time'), 'process KPIs are filtered out of a time study');

        // Regulated profile reaches the AI context; the industry wording comes from the template only.
        $ctx = $this->inTenant($tenant, fn () => app(StudyContextBuilder::class)->build($study->fresh()));
        $this->assertSame($regulated, $ctx['domain']['regulated'] ?? null);
        $this->assertSame('TIME_AND_MOTION', $ctx['study']['methodology']['code']);
        $this->assertNotEmpty($ctx['study']['methodology']['instructions'], 'the registry\'s AI instructions reach the model');

        $runId = $this->postJson("/api/v1/studies/{$study->id}/reports", ['template' => 'study_report', 'format' => 'xlsx'])->assertStatus(202)->json('data.id');
        $run = $this->inTenant($tenant, fn () => ReportRun::query()->findOrFail($runId));
        $this->assertSame('done', $run->status, (string) $run->error);
    }

    /** @return array<string, array{string, string, string}> template, library key, changeover study type */
    public static function phaseTwoIndustries(): array
    {
        return [
            'chemical filtration' => ['chemical', 'chem.filtration.change', 'changeover'],
            'pharma setup' => ['pharma', 'osd.compression.setup', 'changeover'],
            'paper reel change' => ['pulp_paper', 'pp.pm.reel_change', 'winder_set_change'],
            'automotive door' => ['automotive', 'auto.assembly.door', 'die_change'],
        ];
    }

    /** Phase 2 wave 1: SMED and line balancing run on any industry's library, configured only by the template. */
    #[DataProvider('phaseTwoIndustries')]
    public function test_smed_and_line_balancing_run_in_every_industry(string $template, string $library, string $changeoverType): void
    {
        Storage::fake('local');
        [$tenant, $admin] = $this->makeTenant('p2-'.str_replace('_', '-', $template));
        $smed = $this->industryStudy($tenant, $admin, $template, $library, 'smed', ['changeovers_per_year' => 100]);
        $line = $this->industryStudy($tenant, $admin, $template, $library, 'line_balancing', ['available_minutes_per_period' => 60, 'demand_per_period' => 40]);
        $this->addStudyMember($tenant, $smed['study'], $admin, 'lead');
        $this->addStudyMember($tenant, $line['study'], $admin, 'lead');
        $leaves = $this->inTenant($tenant, fn () => array_values(array_filter($smed['nodes'], fn (ProcessNode $n) => $n->id !== $smed['study']->process_node_id && ! $n->children()->exists())));
        $this->assertNotEmpty($leaves);

        $t = CarbonImmutable::parse('2026-09-10 07:00:00', 'UTC');
        foreach ([$smed, $line] as $s) {
            for ($c = 1; $c <= 3; $c++) {
                foreach ($leaves as $i => $node) {
                    $node = $s['nodes'][$node->code];
                    $this->observe($tenant, $s['study'], $admin, $node, 30 + 5 * $i, $t, ['cycle_no' => $c]);
                    $t = $t->addSeconds(30 + 5 * $i);
                }
            }
        }
        $this->actingAsUser($admin);

        // The first element is classified internal and moved to external: the saving is exactly its time.
        $first = 'node:'.$smed['nodes'][$leaves[0]->code]->id;
        $this->patchJson("/api/v1/studies/{$smed['study']->id}", ['settings' => ['smed_elements' => [$first => ['type' => 'internal', 'action' => 'externalize']]]])->assertOk();
        $a = $this->getJson("/api/v1/studies/{$smed['study']->id}/analysis/smed")->assertOk()->json('data');
        $this->assertSame(3, $a['changeovers']);
        $this->assertEquals(30, $a['internal_reduction_s']);
        $this->assertEqualsWithDelta(30 * 100 / 3600, $a['annual']['hours_freed_per_year'], 0.05);

        $b = $this->getJson("/api/v1/studies/{$line['study']->id}/analysis/line-balance")->assertOk()->json('data');
        $this->assertEquals(90, $b['takt_s']);
        $work = array_sum(array_map(fn ($i) => 30 + 5 * $i, array_keys($leaves)));
        $this->assertEqualsWithDelta($work, $b['work_content_s'], 0.01);
        $this->assertSame((int) ceil($work / 90), $b['min_stations']);
        $this->assertGreaterThanOrEqual($b['min_stations'], $b['proposal']['metrics']['stations']);
        $this->assertTrue($b['proposal']['metrics']['meets_takt']);

        $kpis = collect($this->getJson("/api/v1/studies/{$smed['study']->id}/kpis")->assertOk()->json('data'))->keyBy('definition.code');
        $this->assertTrue($kpis->has('changeover_time'));
        $this->assertTrue(collect($this->getJson("/api/v1/studies/{$line['study']->id}/kpis")->json('data'))->contains('definition.code', 'takt_time'));

        foreach ([[$smed, 'smed_report'], [$line, 'line_balance_report']] as [$s, $code]) {
            $run = $this->postJson("/api/v1/studies/{$s['study']->id}/reports", ['format' => 'xlsx'])->assertStatus(202);
            $this->assertSame($code, $run->json('data.template.code'));
            $this->assertSame('done', $this->inTenant($tenant, fn () => ReportRun::query()->findOrFail($run->json('data.id')))->status);
        }

        // The industry template's own changeover study type now maps to SMED.
        $type = $this->inTenant($tenant, fn () => \App\Modules\Configuration\Models\ClassificationValue::query()->where('code', $changeoverType)
            ->whereHas('scheme', fn ($q) => $q->where('code', 'study_type'))->firstOrFail());
        $this->assertSame('smed', $type->meta['method']);
        $this->postJson('/api/v1/studies', ['project_id' => $smed['project']->id, 'code' => 'CO-X', 'name' => 'Changeover', 'method' => 'time_motion', 'study_type_value_id' => $type->id, 'org_unit_id' => $smed['site']->id])
            ->assertStatus(409)->assertJsonPath('error.code', 'study_type_method_mismatch');
    }

    /** @return array<string, array{string, string, string}> template, library key, OEE study type */
    public static function oeeIndustries(): array
    {
        return [
            'automotive stamping' => ['automotive', 'auto.press.run', 'press_oee'],
            'pharma compression' => ['pharma', 'osd.compression.run', 'press_oee'],
            'paper machine' => ['pulp_paper', 'pp.pm.dry', 'machine_oee'],
            'healthcare (generic study type)' => ['healthcare', 'hc.outpatient.registration', 'oee'],
        ];
    }

    /** OEE runs on any industry's library: one hour, a breakdown, a planned stop and a count give hand-checkable figures. */
    #[DataProvider('oeeIndustries')]
    public function test_oee_runs_in_every_industry(string $template, string $library, string $studyType): void
    {
        Storage::fake('local');
        [$tenant, $admin] = $this->makeTenant('oee-'.str_replace('_', '-', $template));
        $s = $this->industryStudy($tenant, $admin, $template, $library, 'oee', ['ideal_cycle_time_s' => 2]);
        $this->addStudyMember($tenant, $s['study'], $admin, 'lead');
        $node = $this->inTenant($tenant, fn () => ProcessNode::query()->find($s['study']->process_node_id));
        $leaf = $this->inTenant($tenant, fn () => $node->children()->exists() ? ProcessNode::query()->where('parent_id', $node->id)->orderBy('sort_order')->first() : $node);
        $state = fn (string $c) => $this->classValue($tenant, 'equipment_state', $c);

        $t = CarbonImmutable::parse('2026-09-10 07:00:00', 'UTC');
        foreach ([['running', 2400], ['breakdown', 600], ['planned_stop', 600]] as [$st, $sec]) {
            $this->observe($tenant, $s['study'], $admin, $leaf, $sec, $t, ['classifications' => [$state($st)]]);
            $t = $t->addSeconds($sec);
        }
        $this->observe($tenant, $s['study'], $admin, $leaf, 0, $t, ['quantity' => 950, 'reject_quantity' => 50, 'unit' => 'units']);
        $this->actingAsUser($admin);

        // PPT 3 000 s, run 2 400 s → A 0.8; ideal 2 000 s → P 0.8333; Q 0.95; OEE = 2 × 950 ÷ 3 000 = 0.6333.
        $a = $this->getJson("/api/v1/studies/{$s['study']->id}/analysis/oee")->assertOk()->json('data');
        $this->assertEqualsWithDelta(0.8, $a['availability'], 1e-4);
        $this->assertEqualsWithDelta(0.8333, $a['performance'], 1e-4);
        $this->assertEqualsWithDelta(0.6333, $a['oee'], 1e-4);
        $this->assertTrue(collect($this->getJson("/api/v1/studies/{$s['study']->id}/kpis")->json('data'))->contains('definition.code', 'oee'));
        $run = $this->postJson("/api/v1/studies/{$s['study']->id}/reports", ['format' => 'pdf'])->assertStatus(202);
        $this->assertSame('oee_report', $run->json('data.template.code'));
        $this->assertSame('done', $this->inTenant($tenant, fn () => ReportRun::query()->findOrFail($run->json('data.id')))->status);

        $type = $this->inTenant($tenant, fn () => \App\Modules\Configuration\Models\ClassificationValue::query()->where('code', $studyType)
            ->whereHas('scheme', fn ($q) => $q->where('code', 'study_type'))->firstOrFail());
        $this->assertSame('oee', $type->meta['method']);
    }

    public function test_regulated_industry_ai_cannot_state_compliance_verdicts(): void
    {
        [$tenant, $admin] = $this->makeTenant('pharmaco');
        $s = $this->industryStudy($tenant, $admin, 'pharma', 'osd.compression.setup', 'time');
        $study = $s['study'];
        $this->addStudyMember($tenant, $study, $admin, 'lead');
        $t = CarbonImmutable::parse('2026-09-10 07:00:00', 'UTC');
        foreach (range(1, 3) as $c) {
            $this->observe($tenant, $study, $admin, $s['nodes']['CMP-SET-01'], 600 + $c, $t);
            $t = $t->addMinutes(15);
        }
        $this->inTenant($tenant, fn () => app(WorkspaceSettings::class)->update('ai', ['enabled' => true]));
        config(['opexos.ai.provider' => 'anthropic', 'opexos.ai.model' => 'claude-test', 'opexos.ai.api_key' => 'sk-test']);
        $reply = fn (string $limitation) => ['model' => 'claude-test', 'usage' => ['input_tokens' => 10, 'output_tokens' => 10],
            'content' => [['type' => 'text', 'text' => json_encode(['patterns' => [], 'confidence' => 'low', 'assumptions' => [], 'limitations' => [$limitation]])]]];
        Http::fake(['api.anthropic.com/*' => Http::sequence()
            ->push($reply('The line clearance was non-compliant with GMP and the batch must be rejected.'))
            ->push($reply('Potential observation for review: line clearance duration varies between cycles; confirm with QA.'))]);

        $this->actingAsUser($admin)->postJson("/api/v1/studies/{$study->id}/ai/patterns")->assertStatus(202)
            ->assertJsonPath('data.status', 'rejected_policy');
        $failure = $this->inTenant($tenant, fn () => AiInteraction::query()->latest('created_at')->first()->failure);
        $this->assertStringContainsString('non-compliant', $failure);
        $this->assertSame('1.2.0', $this->inTenant($tenant, fn () => AiInteraction::query()->latest('created_at')->value('prompt_version')), 'regulated rules (1.1.0) and untrusted-text rules (1.2.0) ship as prompt versions');

        $this->postJson("/api/v1/studies/{$study->id}/ai/patterns")->assertStatus(202)->assertJsonPath('data.status', 'succeeded');
        Http::assertSent(fn ($r) => str_contains($r['system'] ?? json_encode($r->data()), 'potential observation for review') || str_contains(json_encode($r->data()), 'potential observation for review'));
    }
}
