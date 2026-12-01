<?php

namespace Tests\Feature\StudyEngine;

use App\Modules\Engagement\Models\Study;
use App\Modules\Identity\Models\User;
use App\Modules\Reporting\Models\ReportRun;
use App\Modules\Reporting\Models\ReportTemplate;
use App\Modules\Reporting\Services\ReportBuilder;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsStudies;
use Tests\TestCase;

/**
 * Scenario (pharma): OEE of a tablet press over one 8-hour shift.
 *
 *   running 22 200 s · planned break 1 800 s · breakdowns 1 500 s (mechanical) + 1 200 s (electrical)
 *   · setup 900 s · four minor stops of 300 s · 570 000 good + 30 000 rejected tablets
 *   · rated speed 120 000 tablets/h → ideal 0.03 s per tablet
 *
 *   PPT 27 000 s · run 23 400 s → availability 86.67 %
 *   ideal time 18 000 s → performance 76.92 % · quality 95 % · OEE 63.33 % (= 0.03 × 570 000 ÷ 27 000)
 *   MTTR 1 350 s · MTBF 11 700 s
 */
class OeeStudyTest extends TestCase
{
    use BuildsStudies;

    private Tenant $tenant;

    private User $admin;

    private array $ctx;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->tenant, $this->admin] = $this->makeTenant('pressroom');
        $this->ctx = $this->industryStudy($this->tenant, $this->admin, 'pharma', 'osd.compression.run', 'oee', ['ideal_rate_per_hour' => 120000]);
        $this->actingAsUser($this->admin);
    }

    private function state(string $code): array
    {
        return $this->classValue($this->tenant, 'equipment_state', $code);
    }

    private function captureShift(): void
    {
        $node = $this->ctx['nodes']['CMP-RUN'];
        $study = $this->ctx['study'];
        $reason = fn (string $c) => $this->classValue($this->tenant, 'delay_reason', $c);
        $plan = [
            ['setup', 900, null], ['running', 5400, null], ['minor_stop', 300, 'jam'], ['running', 3600, null],
            ['breakdown', 1500, 'mechanical_failure'], ['running', 1800, null], ['planned_stop', 1800, null], ['running', 3600, null],
            ['minor_stop', 300, 'jam'], ['minor_stop', 300, 'starved'], ['running', 3000, null], ['breakdown', 1200, 'electrical_failure'],
            ['running', 4800, null], ['minor_stop', 300, null],
        ];
        $t = CarbonImmutable::parse('2026-09-22 06:00:00', 'UTC');
        foreach ($plan as [$state, $s, $why]) {
            $classes = [$this->state($state)];
            if ($why) {
                $classes[] = $reason($why);
            }
            $this->observe($this->tenant, $study, $this->admin, $node, $s, $t, ['classifications' => $classes]);
            $t = $t->addSeconds($s);
        }
        // Counts at the end of each half of the shift.
        foreach ([[280000, 16000], [290000, 14000]] as $i => [$good, $reject]) {
            $this->observe($this->tenant, $study, $this->admin, $node, 0, CarbonImmutable::parse('2026-09-22 06:00:00', 'UTC')->addHours(4 * ($i + 1)), ['quantity' => $good, 'reject_quantity' => $reject, 'unit' => 'tablets']);
        }
    }

    public function test_oee_is_live_with_its_settings_and_capture(): void
    {
        $m = $this->getJson('/api/v1/methodologies/oee')->assertOk()->json('data');
        $this->assertSame('live', $m['status']);
        $this->assertContains('equipment_states', $m['capture']['modes']);

        $id = $this->ctx['study']->id;
        $this->patchJson("/api/v1/studies/{$id}", ['settings' => ['oee_target' => 1.5]])->assertStatus(422);
        $this->patchJson("/api/v1/studies/{$id}", ['settings' => ['ideal_cycle_time_s' => 0]])->assertStatus(422);
        $this->patchJson("/api/v1/studies/{$id}", ['settings' => ['demand_per_period' => 10]])->assertStatus(422);

        // A count needs the good quantity next to the rejects; rejects are never negative.
        $this->addStudyMember($this->tenant, $this->ctx['study'], $this->admin, 'observer');
        $node = $this->ctx['nodes']['CMP-RUN']->id;
        $base = ['process_node_id' => $node, 'started_at' => '2026-09-22T06:00:00Z', 'duration_ms' => 0, 'submit' => true, 'unit' => 'tablets'];
        $this->postJson("/api/v1/studies/{$id}/observations", $base + ['client_uuid' => (string) Str::uuid(), 'reject_quantity' => 5])->assertStatus(422);
        $this->postJson("/api/v1/studies/{$id}/observations", $base + ['client_uuid' => (string) Str::uuid(), 'quantity' => 10, 'reject_quantity' => -1])->assertStatus(422);
        $this->postJson("/api/v1/studies/{$id}/observations", $base + ['client_uuid' => (string) Str::uuid(), 'quantity' => 10, 'reject_quantity' => 2])
            ->assertCreated()->assertJsonPath('data.reject_quantity', 2);
    }

    public function test_oee_analysis_losses_kpis_and_report(): void
    {
        $this->captureShift();
        $id = $this->ctx['study']->id;

        $a = $this->getJson("/api/v1/studies/{$id}/analysis/oee")->assertOk()->json('data');
        $this->assertEquals(28800, $a['observed_s']);
        $this->assertEquals(27000, $a['planned_production_s']);
        $this->assertEquals(23400, $a['run_s']);
        $this->assertEqualsWithDelta(0.8667, $a['availability'], 1e-4);
        $this->assertEqualsWithDelta(0.7692, $a['performance'], 1e-4);
        $this->assertEqualsWithDelta(0.95, $a['quality'], 1e-4);
        $this->assertEqualsWithDelta(0.6333, $a['oee'], 1e-4);
        $this->assertFalse($a['meets_target']);
        $this->assertSame('tablets', $a['unit']);
        $this->assertEquals(['good' => 570000, 'reject' => 30000, 'total' => 600000], $a['units']);
        $this->assertEquals(['breakdowns' => 2, 'mttr_s' => 1350, 'mtbf_s' => 11700], $a['reliability']);
        $this->assertEqualsWithDelta(28800, array_sum($a['losses']), 0.01, 'the waterfall adds back to observed time');
        $this->assertEquals(23400 - 1200 - 18000, $a['losses']['reduced_speed_s']);

        $this->assertSame('Mechanical failure', $a['stop_reasons'][0]['label']);
        $this->assertSame('breakdown', $a['stop_reasons'][0]['state']);
        $jam = collect($a['stop_reasons'])->firstWhere('label', 'Jam or blockage');
        $this->assertSame(2, $jam['count']);
        $this->assertCount(14, $a['timeline']);
        $this->assertSame('setup', $a['timeline'][0]['state']);
        $this->assertSame([], $a['notes']);

        // A slower rated speed is reported, not hidden.
        $this->patchJson("/api/v1/studies/{$id}", ['settings' => ['ideal_rate_per_hour' => 60000]])->assertOk();
        $slow = $this->getJson("/api/v1/studies/{$id}/analysis/oee")->json('data');
        $this->assertTrue($slow['performance_above_one']);
        $this->assertStringContainsString('above 100 %', $slow['notes'][0]);
        $this->patchJson("/api/v1/studies/{$id}", ['settings' => ['ideal_rate_per_hour' => 120000]])->assertOk();

        $kpis = collect($this->getJson("/api/v1/studies/{$id}/kpis")->assertOk()->json('data'))->keyBy('definition.code');
        $this->assertEqualsWithDelta(63.33, $kpis['oee']['value'], 0.01);
        $this->assertSame('warning', $kpis['oee']['status'], 'below the 65 % warning level, above 50 % critical');
        $this->assertEqualsWithDelta(86.67, $kpis['availability']['value'], 0.01);
        $this->assertEqualsWithDelta(95, $kpis['quality_rate']['value'], 0.01);
        $this->assertEquals(3600, $kpis['downtime']['value']);
        $this->assertEquals(1350, $kpis['mttr']['value']);
        $this->assertArrayNotHasKey('avg_cycle_time', $kpis->all());

        $summary = $this->getJson("/api/v1/studies/{$id}/analysis/summary")->json('data');
        $this->assertSame('OEE', $summary['methodology']['code']);
        $this->assertNull($summary['cycle_mean_s']);
        $this->assertEqualsWithDelta(0.6333, $summary['oee'], 1e-4);

        $evidence = $this->inTenant($this->tenant, fn () => app(\App\Modules\Improvement\Services\EvidenceSnapshot::class)->metric(Study::query()->findOrFail($id), 'oee:stop_reasons[Mechanical failure].time_s'));
        $this->assertEquals(1500, $evidence['value']);
        $ctx = collect($this->inTenant($this->tenant, fn () => app(\App\Modules\Intelligence\Context\StudyContextBuilder::class)->build(Study::query()->findOrFail($id), false))['metrics'])->keyBy('ref');
        $this->assertEqualsWithDelta(63.3, $ctx['oee:oee']['value'], 0.05);

        $doc = $this->inTenant($this->tenant, fn () => app(ReportBuilder::class)->document(ReportTemplate::query()->where('code', 'oee_report')->firstOrFail(), Study::query()->findOrFail($id)));
        $section = collect($doc['sections'])->firstWhere('type', 'oee_analysis');
        $this->assertSame(['waterfall', 'pareto'], collect($section['blocks'])->where('type', 'chart')->pluck('chart')->values()->all());
        $svg = (new \App\Modules\Reporting\Charts\SvgChart)->render('waterfall', collect($section['blocks'])->firstWhere('chart', 'waterfall')['data']);
        $this->assertStringContainsString('Fully productive time', $svg);
        foreach (['pdf', 'xlsx', 'csv'] as $format) {
            $run = $this->postJson("/api/v1/studies/{$id}/reports", ['format' => $format])->assertStatus(202);
            $this->assertSame('oee_report', $run->json('data.template.code'));
            $this->assertSame('done', $this->inTenant($this->tenant, fn () => ReportRun::query()->findOrFail($run->json('data.id')))->status);
        }
    }
}
