<?php

namespace Tests\Feature\Analysis;

use App\Modules\Analysis\Models\MetricSnapshot;
use App\Modules\Configuration\Models\ClassificationValue;
use App\Modules\Engagement\Models\Study;
use App\Modules\Identity\Models\User;
use App\Modules\Operations\Models\Operator;
use App\Modules\Process\Models\ProcessNode;
use App\Modules\Process\Models\StandardTimeVersion;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Tests\Concerns\BuildsStudies;
use Tests\TestCase;

/**
 * Paper-mill reel change: 7 tasks per cycle, 10 cycles, two operators, rating and allowance on.
 * Durations are fixed so every expected figure below is hand-checkable.
 */
class StudyAnalysisTest extends TestCase
{
    use BuildsStudies;

    private Tenant $tenant;

    private User $admin;

    private Study $study;

    /** @var array<string, ProcessNode> */
    private array $nodes;

    /** @var array<string, string> */
    private array $obs = [];

    /** Seconds per task; cycle total = 600 s. RC-02 and RC-05 are crane moves (non-value-adding). */
    private const BASE = ['RC-01' => 60, 'RC-02' => 90, 'RC-03' => 120, 'RC-04' => 80, 'RC-05' => 100, 'RC-06' => 70, 'RC-07' => 80];

    protected function setUp(): void
    {
        parent::setUp();
        [$this->tenant, $this->admin] = $this->makeTenant('mill');
        $s = $this->industryStudy($this->tenant, $this->admin, 'pulp_paper', 'pp.pm.reel_change', 'time_motion', ['rating_enabled' => true, 'allowance_percent' => 12, 'accuracy_target' => 0.05]);
        $this->study = $s['study'];
        $this->nodes = $s['nodes'];
        $this->addStudyMember($this->tenant, $this->study, $this->admin, 'lead');

        [$op1, $op2] = $this->inTenant($this->tenant, fn () => [
            Operator::create(['organization_id' => $s['org']->id, 'code' => 'OP-1']),
            Operator::create(['organization_id' => $s['org']->id, 'code' => 'OP-2']),
        ]);
        $wait = $this->classValue($this->tenant, 'motion', 'wait');
        $crane = $this->classValue($this->tenant, 'delay_reason', 'crane');

        $t = CarbonImmutable::parse('2026-09-01 06:00:00', 'UTC');
        for ($cycle = 1; $cycle <= 10; $cycle++) {
            foreach (self::BASE as $code => $sec) {
                // Alternate operators; OP-2 is consistently 10 % slower on turn-up.
                $op = $cycle % 2 ? $op1 : $op2;
                $d = $sec + ($cycle % 3) - 1; // −1, 0, +1 s variation
                if ($code === 'RC-03' && $op === $op2) {
                    $d = $d * 1.1;
                }
                $extra = ['operator_id' => $op->id, 'performance_rating' => $code === 'RC-03' ? 110 : 100];
                if ($code === 'RC-02' && $cycle <= 4) {
                    // Crane not available: waiting, recorded with a delay reason.
                    $extra['classifications'] = [$wait, $crane];
                }
                $this->obs["{$cycle}:{$code}"] = $this->observe($this->tenant, $this->study, $this->admin, $this->nodes[$code], $d, $t, $extra)->id;
                $t = $t->addSeconds((int) ceil($d));
            }
            $t = $t->addMinutes(30);
        }
        $this->actingAsUser($this->admin);
    }

    public function test_time_analysis_statistics_standard_time_and_sample_size(): void
    {
        $res = $this->getJson("/api/v1/studies/{$this->study->id}/analysis/time")->assertOk();
        $this->assertFalse($res->json('meta.stale'));
        $this->assertSame(70, $res->json('data.observation_count'));
        $el = collect($res->json('data.elements'))->keyBy('element.code');
        $this->assertSame(['RC-01', 'RC-02', 'RC-03', 'RC-04', 'RC-05', 'RC-06', 'RC-07'], $el->keys()->all(), 'elements follow the process map order');

        // RC-01: cycles 1..10 give 60 + (c%3 − 1): 60,61,59,60,61,59,60,61,59,60 → mean 60.0.
        $rc1 = $el['RC-01'];
        $this->assertSame(10, $rc1['stats']['n']);
        $this->assertEqualsWithDelta(60.0, $rc1['stats']['mean_s'], 1e-6);
        $this->assertEqualsWithDelta(59.0, $rc1['stats']['min_s'], 1e-6);
        $this->assertEqualsWithDelta(61.0, $rc1['stats']['max_s'], 1e-6);
        // Rating 100 → normal = observed; allowance 12 % → 67.2 s.
        $this->assertEqualsWithDelta(60.0, $rc1['standard_time']['normal_s'], 1e-6);
        $this->assertEqualsWithDelta(67.2, $rc1['standard_time']['standard_s'], 1e-6);
        $this->assertTrue($rc1['sample_size']['enough']);
        $this->assertStringContainsString('Enough data', $rc1['sample_size']['message']);

        // RC-03: rated 110 on every row → normal = 1.1 × observed.
        $rc3 = $el['RC-03'];
        $this->assertEqualsWithDelta($rc3['stats']['mean_s'] * 1.1, $rc3['standard_time']['normal_s'], 1e-3);
        $this->assertEqualsWithDelta(110.0, $rc3['standard_time']['average_rating'], 1e-6);
        $this->assertSame(10, $rc3['trace']['observation_count']);
    }

    public function test_cycle_motion_value_and_delay_analysis(): void
    {
        $cycle = $this->getJson("/api/v1/studies/{$this->study->id}/analysis/cycle")->assertOk()->json('data');
        $this->assertSame(10, $cycle['cycles_complete']);
        $this->assertCount(10, $cycle['run']);
        $this->assertCount(7, $cycle['run'][0]['observation_ids'], 'each cycle traces to its observations');
        $this->assertSame('RC-03', $cycle['contribution'][0]['element']['code'], 'turn-up is the largest contributor');
        $this->assertEqualsWithDelta(1.0, end($cycle['contribution'])['cumulative_share'], 1e-3);

        $value = $this->getJson("/api/v1/studies/{$this->study->id}/analysis/value")->assertOk()->json('data');
        // NVA = RC-02 + RC-05 + RC-07 (90 + 100 + 80 per cycle, ±variation) out of ~606 s.
        $this->assertEqualsWithDelta(0.44, $value['split']['nva']['share'], 0.01);
        $this->assertEqualsWithDelta(0.33, $value['split']['va']['share'], 0.01);
        $this->assertSame(0, $value['counts']['unclassified'], 'element defaults classify every observation');

        $motion = $this->getJson("/api/v1/studies/{$this->study->id}/analysis/motion")->assertOk()->json('data');
        $waiting = collect($motion['categories'])->firstWhere('semantic', 'waiting');
        $this->assertSame(4, $waiting['count']);
        $this->assertTrue($waiting['waste']);
        $this->assertGreaterThan(0, $motion['waiting_share']);

        $delays = $this->getJson("/api/v1/studies/{$this->study->id}/analysis/delays")->assertOk()->json('data');
        $this->assertSame('crane', $delays['reasons'][0]['code']);
        $this->assertSame(4, $delays['reasons'][0]['cycles_affected']);
        $this->assertEqualsWithDelta(0.4, $delays['reasons'][0]['cycle_frequency'], 1e-6);
    }

    public function test_only_valid_observations_are_analysed(): void
    {
        $voidId = $this->obs['1:RC-01'];
        $correctId = $this->obs['2:RC-01'];
        $excludeId = $this->obs['3:RC-01'];
        $this->postJson("/api/v1/observations/{$voidId}/void", ['reason' => 'Wrong reel'])->assertOk();
        $this->postJson("/api/v1/observations/{$correctId}/correct", ['reason' => 'Stopwatch lap missed', 'duration_ms' => 90_000])->assertCreated();
        $this->postJson("/api/v1/observations/{$excludeId}/quality", ['data_quality' => 'excluded', 'reason' => 'Trial run'])->assertOk();

        $rc1 = collect($this->getJson("/api/v1/studies/{$this->study->id}/analysis/time")->json('data.elements'))->firstWhere('element.code', 'RC-01');
        // 10 − void − exclude = 8 rows; the correction replaces cycle 2 (61 s → 90 s).
        $this->assertSame(8, $rc1['stats']['n']);
        $this->assertEqualsWithDelta(90.0, $rc1['stats']['max_s'], 1e-6);
        $this->assertSame([$this->inTenant($this->tenant, fn () => \App\Modules\Observation\Models\Observation::query()->where('supersedes_id', $correctId)->value('id'))], array_column($rc1['outliers'], 'observation_id'), 'the corrected 90 s is flagged, not removed');
    }

    public function test_snapshots_are_marked_stale_and_recomputed_after_a_correction(): void
    {
        $url = "/api/v1/studies/{$this->study->id}/analysis/time";
        $this->getJson($url)->assertJsonPath('meta.cache', 'computed');
        $this->getJson($url)->assertJsonPath('meta.cache', 'cached');
        $hash = $this->inTenant($this->tenant, fn () => MetricSnapshot::query()->where('study_id', $this->study->id)->where('scope_key', 'time')->value('input_hash'));

        $this->postJson("/api/v1/observations/{$this->obs['5:RC-04']}/correct", ['reason' => 'Lap recorded late', 'duration_ms' => 85_000])->assertCreated();

        // The request's end queued the recompute (sync queue in tests): fresh, new inputs.
        $snap = $this->inTenant($this->tenant, fn () => MetricSnapshot::query()->where('study_id', $this->study->id)->where('scope_key', 'time')->first());
        $this->assertFalse($snap->stale);
        $this->assertNotSame($hash, $snap->input_hash);
        $this->getJson($url)->assertJsonPath('meta.cache', 'cached');
    }

    public function test_value_split_follows_semantics_not_labels(): void
    {
        $before = $this->getJson("/api/v1/studies/{$this->study->id}/analysis/value")->json('data.split');
        $this->inTenant($this->tenant, function () {
            ClassificationValue::query()->where('semantic', 'value_added')->update(['label' => 'Wertschöpfend', 'code' => 'ws']);
            ClassificationValue::query()->where('semantic', 'non_value_added')->update(['label' => 'Verschwendung']);
        });
        $this->postJson("/api/v1/studies/{$this->study->id}/analysis/recompute")->assertStatus(202);
        $after = $this->getJson("/api/v1/studies/{$this->study->id}/analysis/value")->json('data.split');
        $this->assertEquals($before, $after);
    }

    public function test_comparison_reports_significance_and_guards_small_groups(): void
    {
        $cmp = $this->getJson("/api/v1/studies/{$this->study->id}/analysis/comparison?dimension=operator")->assertOk()->json('data');
        $this->assertSame('operator', $cmp['dimension']);
        $rc3 = collect($cmp['elements'])->firstWhere('element.code', 'RC-03');
        $this->assertSame(['OP-1', 'OP-2'], array_column($rc3['groups'], 'label'), 'operators appear by code, never by name');
        $this->assertTrue($rc3['pairs'][0]['comparable']);
        $this->assertLessThan(0.01, $rc3['pairs'][0]['p_value'], 'OP-2 is 10 % slower on turn-up');
        $this->assertStringContainsString('very likely real', $rc3['pairs'][0]['verdict']);

        $rc1 = collect($cmp['elements'])->firstWhere('element.code', 'RC-01');
        $this->assertStringContainsString('could easily be chance', $rc1['pairs'][0]['verdict']);

        // A filter down to 3 cycles leaves fewer than 5 per group.
        $small = $this->getJson("/api/v1/studies/{$this->study->id}/analysis/comparison?dimension=operator&to=2026-09-01&element[]=node:{$this->nodes['RC-03']->id}&from=2026-09-01")->json('data');
        $this->assertSame('live', $this->getJson("/api/v1/studies/{$this->study->id}/analysis/comparison?dimension=operator&from=2026-09-01")->json('meta.cache'));
        $this->assertTrue($small['elements'][0]['pairs'][0]['comparable']);
        $this->inTenant($this->tenant, fn () => null);
        $few = $this->getJson("/api/v1/studies/{$this->study->id}/analysis/comparison?dimension=operator&element[]=node:{$this->nodes['RC-03']->id}&operator_id=".$rc3['groups'][0]['id'])->json('data');
        $this->assertSame([], $few['elements'], 'one group left: nothing to compare');
    }

    public function test_publishing_a_standard_time_records_provenance(): void
    {
        $node = $this->nodes['RC-01'];
        $this->postJson("/api/v1/process-nodes/{$node->id}/standard-times", ['method' => 'time_study', 'study_id' => $this->study->id, 'standard_time_ms' => 1])
            ->assertCreated()->assertJsonPath('data.standard_time_ms', 67200)->assertJsonPath('data.inputs.observations', 10);
        $this->postJson("/api/v1/process-nodes/{$node->id}/standard-times", ['method' => 'manual'])->assertStatus(422)->assertJsonValidationErrors(['standard_time_ms', 'note'], 'error.details');

        $history = $this->getJson("/api/v1/process-nodes/{$node->id}/standard-times")->assertOk()->json('data');
        $this->assertSame(67200, $history['current_ms']);
        $this->assertSame($this->study->id, $history['versions'][0]['study']['id']);
        $this->assertEqualsWithDelta(12.0, $history['versions'][0]['inputs']['standard_time']['allowance_percent'], 1e-9);
        $this->assertTrue($this->inTenant($this->tenant, fn () => \App\Modules\Audit\Models\AuditLog::query()->where('event', 'process_node.standard_time_published')->where('subject_id', $node->id)->exists()));
        $this->assertSame(1, $this->inTenant($this->tenant, fn () => StandardTimeVersion::query()->count()));

        // Direct edits are refused: standards always carry provenance.
        $this->patchJson("/api/v1/process-nodes/{$node->id}", ['standard_time_ms' => 5000])->assertStatus(409)->assertJsonPath('error.code', 'standard_time_via_publish');
    }

    public function test_viewers_see_analysis_only_once_the_study_is_in_review(): void
    {
        $viewer = $this->makeUser($this->tenant, 'customer_viewer');
        $this->actingAsUser($viewer)->getJson("/api/v1/studies/{$this->study->id}/analysis/time")->assertForbidden();
        $this->inTenant($this->tenant, fn () => $this->study->forceFill(['status' => 'review'])->save());
        $this->actingAsUser($viewer)->getJson("/api/v1/studies/{$this->study->id}/analysis/time")->assertOk();
        $this->actingAsUser($viewer)->postJson("/api/v1/studies/{$this->study->id}/analysis/recompute")->assertForbidden();
        $this->actingAsUser($viewer)->getJson("/api/v1/studies/{$this->study->id}/analysis/nonsense")->assertNotFound();
    }

    public function test_another_tenant_cannot_read_the_analysis(): void
    {
        $this->getJson("/api/v1/studies/{$this->study->id}/analysis/summary")->assertOk();
        [, $otherAdmin] = $this->makeTenant('rival');
        $this->actingAsUser($otherAdmin)->getJson("/api/v1/studies/{$this->study->id}/analysis/time")->assertNotFound();
    }
}
