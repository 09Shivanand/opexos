<?php

namespace Tests\Feature\StudyEngine;

use App\Modules\Engagement\Models\Study;
use App\Modules\Identity\Models\User;
use App\Modules\Reporting\Models\ReportRun;
use App\Modules\Reporting\Models\ReportTemplate;
use App\Modules\Reporting\Services\ReportBuilder;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Tests\Concerns\BuildsStudies;
use Tests\TestCase;

/**
 * Scenario (pharma): SMED on a tablet-press setup. Three changeovers, each one cycle:
 *
 *   CMP-SET-01 300 · -02 600 · -03 900/960/1020 (mean 960) · -04 480 · -05 240 · -06 180
 *   → 2 760 s per changeover, all of it machine-stopped today (06 is not classified yet).
 *
 * Plan: 02 move to external · 03 reduce 50 % · 04 reduce 25 % · 01, 05 keep (internal).
 *   proposed internal = 300 + 0 + 480 + 360 + 240 + 180 = 1 560 s, external 600 s
 *   reduction 1 200 s (43.48 %) · 400 changeovers a year → 133.3 h freed.
 */
class SmedStudyTest extends TestCase
{
    use BuildsStudies;

    private Tenant $tenant;

    private User $admin;

    private array $ctx;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->tenant, $this->admin] = $this->makeTenant('tablets');
        $this->ctx = $this->industryStudy($this->tenant, $this->admin, 'pharma', 'osd.compression.setup', 'smed');
        $this->actingAsUser($this->admin);
    }

    private function key(string $code): string
    {
        return 'node:'.$this->ctx['nodes'][$code]->id;
    }

    private function captureChangeovers(): void
    {
        $study = $this->ctx['study'];
        foreach ([1, 2, 3] as $c) {
            $t = CarbonImmutable::parse('2026-09-0'.($c + 1).' 06:00:00', 'UTC');
            foreach (['CMP-SET-01' => 300, 'CMP-SET-02' => 600, 'CMP-SET-03' => 900 + 60 * ($c - 1), 'CMP-SET-04' => 480, 'CMP-SET-05' => 240, 'CMP-SET-06' => 180] as $code => $s) {
                $this->observe($this->tenant, $study, $this->admin, $this->ctx['nodes'][$code], $s, $t, ['cycle_no' => $c]);
                $t = $t->addSeconds($s);
            }
        }
    }

    public function test_smed_is_a_live_methodology_with_its_own_settings(): void
    {
        $m = $this->getJson('/api/v1/methodologies/smed')->assertOk()->json('data');
        $this->assertSame('live', $m['status']);
        $this->assertSame('smed_report', $m['report_template']);
        $this->assertContains('smed', $m['analyses']);

        $id = $this->ctx['study']->id;
        $this->patchJson("/api/v1/studies/{$id}", ['settings' => ['smed_elements' => ['CMP-SET-01' => ['type' => 'internal']]]])
            ->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['settings.smed_elements']]]);
        $this->patchJson("/api/v1/studies/{$id}", ['settings' => ['smed_elements' => [$this->key('CMP-SET-03') => ['type' => 'internal', 'action' => 'reduce']]]])
            ->assertStatus(422);
        $this->patchJson("/api/v1/studies/{$id}", ['settings' => ['smed_elements' => [$this->key('CMP-SET-03') => ['type' => 'sideways']]]])
            ->assertStatus(422);
        $this->patchJson("/api/v1/studies/{$id}", ['settings' => ['stations' => [['code' => 'S1', 'name' => 'One']]]])
            ->assertStatus(422)->assertJsonPath('error.details.settings.0', fn ($m) => str_contains($m, 'stations'));
        // Time-study analyses that do not fit a changeover are not offered.
        $this->getJson("/api/v1/studies/{$id}/analysis/line-balance")->assertStatus(409);
    }

    public function test_changeover_analysis_plan_kpis_and_report(): void
    {
        $this->captureChangeovers();
        $id = $this->ctx['study']->id;

        $before = $this->getJson("/api/v1/studies/{$id}/analysis/smed")->assertOk()->json('data');
        $this->assertSame(3, $before['changeovers']);
        $this->assertEquals(2760, $before['changeover_stats']['mean_s']);
        $this->assertEquals(2760, $before['current']['internal_s'], 'Unclassified work counts as machine-stopped.');
        $this->assertCount(6, $before['unclassified']);
        $this->assertEquals(960, collect($before['elements'])->firstWhere('code', 'CMP-SET-03')['per_changeover_s']);
        $this->assertStringContainsString('not yet classified', $before['notes'][0]);

        $this->patchJson("/api/v1/studies/{$id}", ['settings' => [
            'smed_elements' => [
                $this->key('CMP-SET-01') => ['type' => 'internal', 'action' => 'keep'],
                $this->key('CMP-SET-02') => ['type' => 'internal', 'action' => 'externalize', 'note' => 'Stage change parts on a trolley before the run ends'],
                $this->key('CMP-SET-03') => ['type' => 'internal', 'action' => 'reduce', 'reduction_pct' => 50],
                $this->key('CMP-SET-04') => ['type' => 'internal', 'action' => 'reduce', 'reduction_pct' => 25],
                $this->key('CMP-SET-05') => ['type' => 'internal'],
            ],
            'changeovers_per_year' => 400,
            'downtime_cost_per_hour' => 250,
        ]])->assertOk()->assertJsonPath('data.settings.changeovers_per_year', 400);

        $a = $this->getJson("/api/v1/studies/{$id}/analysis/smed")->assertOk()->json('data');
        $this->assertEquals(['internal_s' => 2760, 'external_s' => 0, 'total_s' => 2760], $a['current']);
        $this->assertEquals(['internal_s' => 1560, 'external_s' => 600, 'total_s' => 2160], $a['proposed']);
        $this->assertEquals(1200, $a['internal_reduction_s']);
        $this->assertEqualsWithDelta(0.4348, $a['internal_reduction_share'], 1e-4);
        $this->assertEquals(['externalize' => 600, 'eliminate' => 0, 'reduce' => 600], $a['by_action']);
        $this->assertEqualsWithDelta(133.3, $a['annual']['hours_freed_per_year'], 0.05);
        $this->assertEqualsWithDelta(33333.33, $a['annual']['value_per_year'], 0.5);
        $this->assertSame([$this->key('CMP-SET-06')], $a['unclassified']);
        $this->assertSame('Stage change parts on a trolley before the run ends', collect($a['elements'])->firstWhere('code', 'CMP-SET-02')['note']);
        $this->assertCount(3, $a['run']);
        $this->assertEquals(2700, $a['run'][0]['total_s']);

        $summary = $this->getJson("/api/v1/studies/{$id}/analysis/summary")->assertOk()->json('data');
        $this->assertSame('SMED', $summary['methodology']['code']);
        $this->assertSame(3, $summary['changeovers']);
        $this->assertEquals(1560, $summary['proposed_internal_s']);

        $kpis = collect($this->getJson("/api/v1/studies/{$id}/kpis")->assertOk()->json('data'))->keyBy('definition.code');
        $this->assertEquals(2760, $kpis['changeover_time']['value']);
        $this->assertEquals(2760, $kpis['internal_setup_time']['value']);
        $this->assertEquals(1560, $kpis['proposed_changeover_time']['value']);
        $this->assertEqualsWithDelta(43.48, $kpis['changeover_reduction']['value'], 0.01);
        $this->assertSame('ok', $kpis['changeover_reduction']['status'], 'Under the 50 % target but above the 25 % warning level.');
        $this->assertArrayNotHasKey('takt_time', $kpis->all());

        // Findings can cite the changeover figures, and the AI context carries them with their references.
        $evidence = $this->inTenant($this->tenant, fn () => app(\App\Modules\Improvement\Services\EvidenceSnapshot::class)->metric(Study::query()->findOrFail($id), 'smed:elements[CMP-SET-02].per_changeover_s'));
        $this->assertEquals(600, $evidence['value']);
        $this->assertSame('Collect change parts', $evidence['context']);
        $ctx = $this->inTenant($this->tenant, fn () => app(\App\Modules\Intelligence\Context\StudyContextBuilder::class)->build(Study::query()->findOrFail($id), false));
        $metrics = collect($ctx['metrics'])->keyBy('ref');
        $this->assertEquals(1560, $metrics['smed:proposed.internal_s']['value']);
        $this->assertEquals(1, $metrics['summary:unclassified_elements']['value']);
        $this->assertSame('SMED', $ctx['study']['methodology']['code']);

        // The methodology's report, with the changeover section and both new chart kinds rendered.
        $doc = $this->inTenant($this->tenant, fn () => app(ReportBuilder::class)->document(ReportTemplate::query()->where('code', 'smed_report')->firstOrFail(), Study::query()->findOrFail($id)));
        $section = collect($doc['sections'])->firstWhere('type', 'changeover_analysis');
        $this->assertNotNull($section);
        $this->assertSame(['segments', 'bar', 'run'], collect($section['blocks'])->where('type', 'chart')->pluck('chart')->values()->all());
        $svg = (new \App\Modules\Reporting\Charts\SvgChart)->render('segments', collect($section['blocks'])->firstWhere('chart', 'segments')['data']);
        $this->assertStringContainsString('Internal (machine stopped)', $svg);

        foreach (['pdf', 'xlsx'] as $format) {
            $run = $this->postJson("/api/v1/studies/{$id}/reports", ['format' => $format])->assertStatus(202);
            $this->assertSame('smed_report', $run->json('data.template.code'));
            $this->assertSame('done', $this->inTenant($this->tenant, fn () => ReportRun::query()->findOrFail($run->json('data.id')))->status);
        }
    }
}
