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
 * Scenario (automotive): balance trim stations 05 (door) and 06 (harness) against takt.
 *
 *   door     T1-05-01 12 · -02 18 · -03 20 · -04 15 · -05 10   = 75 s
 *   harness  T1-06-01  8 · -02 25 · -03 22                     = 55 s     work content 130 s
 *   takt     450 min ÷ 540 units = 50 s → at least ⌈130 ÷ 50⌉ = 3 stations
 *
 * Today (2 stations): cycle 75 s at ST05, efficiency 130 ÷ 150 = 86.7 %, 48 per hour, misses takt.
 * Proposal keeping the task order: [01 02 03] 50 · [04 05 06-01] 33 · [06-02 06-03] 47.
 * Proposal with free order (largest candidate): [06-02 06-03] 47 · [03 02 01] 50 · [04 05 06-01] 33.
 */
class LineBalanceStudyTest extends TestCase
{
    use BuildsStudies;

    private const TIMES = ['T1-05-01' => 12, 'T1-05-02' => 18, 'T1-05-03' => 20, 'T1-05-04' => 15, 'T1-05-05' => 10, 'T1-06-01' => 8, 'T1-06-02' => 25, 'T1-06-03' => 22];

    private Tenant $tenant;

    private User $admin;

    private array $ctx;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->tenant, $this->admin] = $this->makeTenant('trimline');
        $this->ctx = $this->industryStudy($this->tenant, $this->admin, 'automotive', 'auto.assembly', 'line_balancing');
        $this->actingAsUser($this->admin);
    }

    private function key(string $code): string
    {
        return 'node:'.$this->ctx['nodes'][$code]->id;
    }

    private function capture(): void
    {
        foreach ([1, 2, 3] as $c) {
            $t = CarbonImmutable::parse('2026-09-08 07:00:00', 'UTC')->addMinutes(10 * $c);
            foreach (self::TIMES as $code => $s) {
                // Small, symmetric variation on the first task keeps the mean exact.
                $sec = $code === 'T1-05-01' ? $s + ($c - 2) : $s;
                $this->observe($this->tenant, $this->ctx['study'], $this->admin, $this->ctx['nodes'][$code], $sec, $t, ['cycle_no' => $c]);
                $t = $t->addSeconds($sec);
            }
        }
    }

    private function settings(array $extra = []): array
    {
        $assign = [];
        foreach (array_keys(self::TIMES) as $code) {
            $assign[$this->key($code)] = str_starts_with($code, 'T1-05') ? 'ST05' : 'ST06';
        }

        return array_replace([
            'stations' => [['code' => 'ST05', 'name' => 'Door fitment'], ['code' => 'ST06', 'name' => 'Wiring harness']],
            'element_stations' => $assign,
            'available_minutes_per_period' => 450,
            'demand_per_period' => 540,
        ], $extra);
    }

    /** @return list<list<string>> */
    private static function codes(array $stations): array
    {
        return array_map(fn ($s) => array_column($s['tasks'], 'code'), $stations);
    }

    public function test_settings_are_validated(): void
    {
        $id = $this->ctx['study']->id;
        $r = $this->patchJson("/api/v1/studies/{$id}", ['settings' => ['stations' => [['code' => 'ST05', 'name' => 'A']], 'element_stations' => [$this->key('T1-05-01') => 'ST99']]])->assertStatus(422);
        $this->assertStringContainsString('ST99', $r->json('error.details')['settings.element_stations'][0]);
        $this->patchJson("/api/v1/studies/{$id}", ['settings' => ['stations' => [['code' => 'A', 'name' => 'A'], ['code' => 'A', 'name' => 'B']]]])->assertStatus(422);
        $this->patchJson("/api/v1/studies/{$id}", ['settings' => ['precedence_mode' => 'custom', 'precedence' => [
            $this->key('T1-05-01') => [$this->key('T1-05-02')], $this->key('T1-05-02') => [$this->key('T1-05-03')], $this->key('T1-05-03') => [$this->key('T1-05-01')],
        ]]])->assertStatus(422);
        $this->assertStringContainsString('loop', $this->patchJson("/api/v1/studies/{$id}", ['settings' => ['precedence_mode' => 'custom', 'precedence' => [
            $this->key('T1-05-01') => [$this->key('T1-05-01')],
        ]]])->json('error.details')['settings.precedence'][0]);
        $this->patchJson("/api/v1/studies/{$id}", ['settings' => ['smed_elements' => []]])->assertStatus(422);
        $this->patchJson("/api/v1/studies/{$id}", ['settings' => $this->settings()])->assertOk()
            ->assertJsonPath('data.settings.precedence_mode', 'sequence')->assertJsonPath('data.settings.time_basis', 'standard');
    }

    public function test_line_balance_analysis_proposal_kpis_and_report(): void
    {
        $this->capture();
        $id = $this->ctx['study']->id;

        $empty = $this->getJson("/api/v1/studies/{$id}/analysis/line-balance")->assertOk()->json('data');
        $this->assertNull($empty['takt_s']);
        $this->assertNull($empty['proposal']);
        $this->assertEquals(130, $empty['work_content_s']);
        $this->assertCount(8, $empty['unassigned']);
        $this->assertCount(2, $empty['notes']);
        // The activity headings above the timed tasks are not reported as missing tasks.
        $this->assertSame([], $empty['not_observed']);

        $this->patchJson("/api/v1/studies/{$id}", ['settings' => $this->settings()])->assertOk();
        $a = $this->getJson("/api/v1/studies/{$id}/analysis/line-balance")->assertOk()->json('data');
        $this->assertEquals(50, $a['takt_s']);
        $this->assertSame(3, $a['min_stations']);
        $this->assertSame(3, $a['cycles_observed']);
        $this->assertEquals([75, 55], array_column($a['stations'], 'load_s'));
        $this->assertSame([true, true], array_column($a['stations'], 'over_takt'), 'Both stations exceed the 50 s takt.');
        $m = $a['current'];
        $this->assertSame('ST05', $m['bottleneck']);
        $this->assertEquals(75, $m['cycle_time_s']);
        $this->assertEqualsWithDelta(0.8667, $m['efficiency'], 1e-4);
        $this->assertEquals(48, $m['capacity_per_hour']);
        $this->assertFalse($m['meets_takt']);

        $p = $a['proposal'];
        $this->assertSame([['T1-05-01', 'T1-05-02', 'T1-05-03'], ['T1-05-04', 'T1-05-05', 'T1-06-01'], ['T1-06-02', 'T1-06-03']], self::codes($p['stations']));
        $this->assertEquals([50, 33, 47], array_column($p['stations'], 'load_s'));
        $this->assertTrue($p['metrics']['meets_takt']);
        $this->assertEqualsWithDelta(17.26, $p['metrics']['smoothness_index'], 0.01);

        $this->patchJson("/api/v1/studies/{$id}", ['settings' => ['precedence_mode' => 'free']])->assertOk();
        $free = $this->getJson("/api/v1/studies/{$id}/analysis/line-balance")->assertOk()->json('data.proposal');
        $this->assertSame([['T1-06-02', 'T1-06-03'], ['T1-05-03', 'T1-05-02', 'T1-05-01'], ['T1-05-04', 'T1-05-05', 'T1-06-01']], self::codes($free['stations']));

        // Allowance flows through standard time into the task times.
        $this->patchJson("/api/v1/studies/{$id}", ['settings' => ['allowance_percent' => 10, 'precedence_mode' => 'sequence']])->assertOk();
        $withAllowance = $this->getJson("/api/v1/studies/{$id}/analysis/line-balance")->assertOk()->json('data');
        $this->assertEqualsWithDelta(143, $withAllowance['work_content_s'], 0.01);
        $this->assertSame(3, $withAllowance['min_stations']);
        $this->patchJson("/api/v1/studies/{$id}", ['settings' => ['time_basis' => 'observed']])->assertOk();
        $this->assertEqualsWithDelta(130, $this->getJson("/api/v1/studies/{$id}/analysis/line-balance")->json('data.work_content_s'), 0.01);

        $kpis = collect($this->getJson("/api/v1/studies/{$id}/kpis")->assertOk()->json('data'))->keyBy('definition.code');
        $this->assertEquals(50, $kpis['takt_time']['value']);
        $this->assertEquals(75, $kpis['line_cycle_time']['value']);
        $this->assertEqualsWithDelta(86.67, $kpis['balance_efficiency']['value'], 0.01);
        $this->assertSame('ok', $kpis['balance_efficiency']['status'], 'Below the 90 % target, above the 80 % warning level.');
        $this->assertEquals(2, $kpis['station_count']['value']);
        $this->assertEquals(3, $kpis['theoretical_min_stations']['value']);
        $this->assertEquals(48, $kpis['line_capacity_per_hour']['value']);
        $this->assertArrayNotHasKey('changeover_time', $kpis->all());

        $evidence = $this->inTenant($this->tenant, fn () => app(\App\Modules\Improvement\Services\EvidenceSnapshot::class)->metric(Study::query()->findOrFail($id), 'line-balance:stations[ST05].load_s'));
        $this->assertEquals(75, $evidence['value']);
        $ctx = collect($this->inTenant($this->tenant, fn () => app(\App\Modules\Intelligence\Context\StudyContextBuilder::class)->build(Study::query()->findOrFail($id), false))['metrics'])->keyBy('ref');
        $this->assertEquals(50, $ctx['line-balance:takt_s']['value']);
        $this->assertEquals(3, $ctx['line-balance:proposal.metrics.stations']['value']);

        $doc = $this->inTenant($this->tenant, fn () => app(ReportBuilder::class)->document(ReportTemplate::query()->where('code', 'line_balance_report')->firstOrFail(), Study::query()->findOrFail($id)));
        $section = collect($doc['sections'])->firstWhere('type', 'line_balance');
        $this->assertSame(['yamazumi', 'yamazumi'], collect($section['blocks'])->where('type', 'chart')->pluck('chart')->values()->all());
        $svg = (new \App\Modules\Reporting\Charts\SvgChart)->render('yamazumi', collect($section['blocks'])->firstWhere('chart', 'yamazumi')['data']);
        $this->assertStringContainsString('Takt 50.0', $svg);
        $this->assertStringContainsString('75.0 ▲', $svg, 'A station over takt is marked.');

        foreach (['pdf', 'xlsx'] as $format) {
            $run = $this->postJson("/api/v1/studies/{$id}/reports", ['format' => $format])->assertStatus(202);
            $this->assertSame('line_balance_report', $run->json('data.template.code'));
            $this->assertSame('done', $this->inTenant($this->tenant, fn () => ReportRun::query()->findOrFail($run->json('data.id')))->status);
        }
    }
}
