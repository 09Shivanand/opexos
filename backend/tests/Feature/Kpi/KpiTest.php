<?php

namespace Tests\Feature\Kpi;

use App\Modules\Engagement\Models\Study;
use App\Modules\Identity\Models\User;
use App\Modules\Kpi\Models\KpiDefinition;
use App\Modules\Kpi\Models\KpiValue;
use App\Modules\Kpi\Services\KpiService;
use App\Modules\Process\Models\ProcessNode;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Tests\Concerns\BuildsStudies;
use Tests\TestCase;

class KpiTest extends TestCase
{
    use BuildsStudies;

    private Tenant $tenant;

    private User $admin;

    private Study $study;

    /** @var array<string, ProcessNode> */
    private array $nodes;

    /** @var list<string> */
    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();
        [$this->tenant, $this->admin] = $this->makeTenant('kpi');
        $s = $this->industryStudy($this->tenant, $this->admin, 'automotive', 'auto.assembly.door', 'time');
        $this->study = $s['study'];
        $this->nodes = $s['nodes'];
        $wait = $this->classValue($this->tenant, 'motion', 'wait');
        $t = CarbonImmutable::parse('2026-09-02 08:00:00', 'UTC');
        // 6 cycles; each element once per cycle; the first element waits for parts in cycles 1-3.
        $elements = array_values(array_filter($this->nodes, fn ($n) => $n->id !== $this->study->process_node_id));
        for ($c = 1; $c <= 6; $c++) {
            foreach ($elements as $i => $node) {
                $extra = $i === 0 && $c <= 3 ? ['classifications' => [$wait]] : [];
                $this->ids[] = $this->observe($this->tenant, $this->study, $this->admin, $node, 10 + $i, $t, $extra)->id;
                $t = $t->addSeconds(10 + $i);
            }
        }
        $this->actingAsUser($this->admin);
    }

    public function test_template_kpis_compute_from_captured_data(): void
    {
        $kpis = collect($this->getJson("/api/v1/studies/{$this->study->id}/kpis")->assertOk()->json('data'))->keyBy('definition.code');
        $n = count(array_filter($this->nodes, fn ($x) => $x->id !== $this->study->process_node_id));
        $cycle = array_sum(range(10, 9 + $n));
        $this->assertEqualsWithDelta($cycle, $kpis['avg_cycle_time']['value'], 1e-6);
        $this->assertEqualsWithDelta($cycle, $kpis['station_cycle_time']['value'], 1e-6, 'the industry template adds its own KPI');
        $this->assertEqualsWithDelta(0.0, $kpis['cycle_time_variation']['value'], 1e-6);
        $this->assertSame('ok', $kpis['cycle_time_variation']['status']);
        // Waiting: 3 × 10 s out of 6 cycles.
        $this->assertEqualsWithDelta(30 / (6 * $cycle) * 100, $kpis['waiting_share']['value'], 1e-4);
        $this->assertEquals(['wait_time' => 30, 'observed_time' => 6 * $cycle], $kpis['waiting_share']['inputs'], 'the inputs used are shown with the value');
        $this->assertSame('no_data', $kpis['batch_duration']['status'], 'no batches: shown as No data, not 0');
        $this->assertNull($kpis['batch_duration']['value']);
    }

    public function test_kpis_recompute_after_a_correction(): void
    {
        $this->getJson("/api/v1/studies/{$this->study->id}/kpis")->assertOk();
        $before = $this->inTenant($this->tenant, fn () => KpiValue::query()->whereHas('definition', fn ($q) => $q->where('code', 'avg_cycle_time'))->count());
        $this->postJson("/api/v1/observations/{$this->ids[0]}/correct", ['reason' => 'Timer started late', 'duration_ms' => 70_000])->assertCreated();

        $kpis = collect($this->getJson("/api/v1/studies/{$this->study->id}/kpis")->json('data'))->keyBy('definition.code');
        $this->assertGreaterThan(0, $kpis['cycle_time_variation']['value']);
        $this->assertSame(1, $kpis['avg_cycle_time']['trend'], 'cycle time went up');
        $after = $this->inTenant($this->tenant, fn () => KpiValue::query()->whereHas('definition', fn ($q) => $q->where('code', 'avg_cycle_time'))->count());
        $this->assertSame($before + 1, $after, 'history keeps the previous value');
        $this->assertCount(2, $kpis['avg_cycle_time']['history']);
    }

    public function test_status_thresholds_by_direction(): void
    {
        $def = fn (string $dir, ?float $t, ?float $w, ?float $c) => new KpiDefinition(['direction' => $dir, 'target' => $t, 'warning' => $w, 'critical' => $c]);

        $lower = $def('lower_is_better', 5, 10, 20);
        $this->assertSame('ok', KpiService::status(4, $lower));
        $this->assertSame('ok', KpiService::status(9.99, $lower));
        $this->assertSame('warning', KpiService::status(10, $lower));
        $this->assertSame('critical', KpiService::status(25, $lower));
        $this->assertSame('no_data', KpiService::status(null, $lower));

        $higher = $def('higher_is_better', 85, 75, 60);
        $this->assertSame('ok', KpiService::status(90, $higher));
        $this->assertSame('warning', KpiService::status(70, $higher));
        $this->assertSame('critical', KpiService::status(60, $higher));

        $this->assertSame('warning', KpiService::status(6, $def('lower_is_better', 5, null, null)), 'target only: missing it is a warning');
        $this->assertSame('ok', KpiService::status(4, $def('higher_is_better', null, null, null)));

        $band = $def('target_band', 100, 5, 10);
        $this->assertSame('ok', KpiService::status(103, $band));
        $this->assertSame('warning', KpiService::status(94, $band));
        $this->assertSame('critical', KpiService::status(111, $band));
    }

    public function test_kpi_builder_validates_previews_and_saves(): void
    {
        $this->postJson('/api/v1/kpi-definitions/validate', ['formula' => 'ratio(wait, observed_time)'])->assertOk()
            ->assertJsonPath('data.valid', false)->assertJsonPath('data.column', 7)->assertJsonPath('data.error', 'Unknown variable “wait” at column 7');
        $this->postJson('/api/v1/kpi-definitions/validate', ['formula' => 'ratio(wait_time, observed_time) * 100'])->assertJsonPath('data.valid', true)
            ->assertJsonPath('data.variables', ['wait_time', 'observed_time']);
        $this->getJson('/api/v1/kpi-language')->assertOk()->assertJsonFragment(['name' => 'cycle_times', 'kind' => 'list']);

        $preview = $this->postJson('/api/v1/kpi-definitions/preview', ['formula' => 'max(cycle_times) - min(cycle_times)', 'study_id' => $this->study->id])->assertOk();
        $this->assertEqualsWithDelta(0.0, $preview->json('data.value'), 1e-9);
        $this->assertSame(6, $preview->json('data.inputs.cycle_times.count'));

        $this->postJson('/api/v1/kpi-definitions', ['code' => 'bad', 'name' => 'Bad', 'formula' => 'cycle_time +'])->assertStatus(422)->assertJsonValidationErrors(['formula'], 'error.details');
        $id = $this->postJson('/api/v1/kpi-definitions', ['code' => 'nva_per_cycle', 'name' => 'NVA per cycle', 'unit' => 's', 'formula' => 'ratio(nva_time, cycle_count)', 'direction' => 'lower_is_better', 'warning' => 5, 'critical' => 10])
            ->assertCreated()->json('data.id');
        $this->postJson('/api/v1/kpi-definitions', ['code' => 'nva_per_cycle', 'name' => 'Dup', 'formula' => 'cycle_time'])->assertStatus(422);
        $this->patchJson("/api/v1/kpi-definitions/{$id}", ['target' => 3])->assertOk()->assertJsonPath('data.target', 3);
        $this->assertTrue($this->inTenant($this->tenant, fn () => \App\Modules\Audit\Models\AuditLog::query()->where('subject_id', $id)->exists()), 'definition changes are audited');

        // Editing a template KPI marks it customised so template updates do not overwrite it.
        $tpl = $this->inTenant($this->tenant, fn () => KpiDefinition::query()->where('code', 'waiting_share')->value('id'));
        $this->patchJson("/api/v1/kpi-definitions/{$tpl}", ['target' => 3])->assertJsonPath('data.is_customised', true);
    }

    public function test_filters_restrict_inputs(): void
    {
        $first = array_values(array_filter($this->nodes, fn ($n) => $n->id !== $this->study->process_node_id))[0];
        $r = $this->postJson('/api/v1/kpi-definitions/preview', ['formula' => 'observed_time', 'study_id' => $this->study->id, 'filters' => ['element_codes' => [$first->code]]])->assertOk();
        $this->assertEqualsWithDelta(60.0, $r->json('data.value'), 1e-9);
        $this->postJson('/api/v1/kpi-definitions/preview', ['formula' => 'observed_time', 'study_id' => $this->study->id, 'filters' => ['semantics' => ['waiting']]])->assertJsonPath('data.value', 30);
    }

    public function test_viewers_and_other_tenants(): void
    {
        $viewer = $this->makeUser($this->tenant, 'executive_viewer');
        $this->actingAsUser($viewer)->getJson("/api/v1/studies/{$this->study->id}/kpis")->assertForbidden();
        $this->actingAsUser($viewer)->postJson('/api/v1/kpi-definitions', ['code' => 'x', 'name' => 'X', 'formula' => 'cycle_time'])->assertForbidden();
        $this->actingAsUser($viewer)->getJson('/api/v1/kpi-definitions')->assertOk();

        [, $other] = $this->makeTenant('other');
        $this->actingAsUser($other)->getJson("/api/v1/studies/{$this->study->id}/kpis")->assertNotFound();
        $this->actingAsUser($other)->postJson('/api/v1/kpi-definitions/preview', ['formula' => 'cycle_time', 'study_id' => $this->study->id])->assertStatus(422);
    }
}
