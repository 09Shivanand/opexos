<?php

namespace Tests\Feature\StudyEngine;

use App\Modules\Observation\Models\SamplingSlot;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsStudies;
use Tests\TestCase;

/**
 * Scenario B (pharma): compression-room activity study by work sampling. 20 fixed-interval
 * samples: working 10, documenting 3, walking 1, waiting 4, idle 2 →
 * productive 50 %, support 20 %, waiting 20 %, idle 10 %, utilisation 70 %.
 */
class WorkSamplingTest extends TestCase
{
    use BuildsStudies;

    public function test_activity_shares_utilisation_and_kpis(): void
    {
        [$tenant, $admin] = $this->makeTenant('tabletco');
        $s = $this->industryStudy($tenant, $admin, 'pharma', 'osd.compression.run', 'work_sampling', ['sampling_interval_seconds' => 600, 'randomised' => false]);
        $study = $s['study'];
        $this->addStudyMember($tenant, $study, $admin, 'lead');
        $this->actingAsUser($admin);

        $start = now()->startOfMinute();
        $plan = $this->postJson("/api/v1/studies/{$study->id}/sampling-plan", ['window_start' => $start->toIso8601String(), 'window_end' => $start->copy()->addSeconds(600 * 20)->toIso8601String(), 'randomised' => false])
            ->assertCreated()->assertJsonPath('data.slots', 20)->json('data.id');
        $slots = $this->inTenant($tenant, fn () => SamplingSlot::query()->where('plan_id', $plan)->orderBy('planned_at')->get());

        $sequence = [...array_fill(0, 10, 'working'), ...array_fill(0, 3, 'documenting'), 'walking', ...array_fill(0, 4, 'waiting'), 'idle', 'idle'];
        foreach ($slots as $i => $slot) {
            $this->postJson("/api/v1/studies/{$study->id}/observations", [
                'client_uuid' => (string) Str::uuid(), 'process_node_id' => $study->process_node_id, 'sampling_slot_id' => $slot->id,
                'started_at' => $slot->planned_at->toIso8601String(), 'duration_ms' => 0, 'submit' => true,
                'classifications' => [$this->classValue($tenant, 'sampling_category', $sequence[$i])],
            ])->assertCreated();
        }
        $this->postJson("/api/v1/studies/{$study->id}/observations", [
            'client_uuid' => (string) Str::uuid(), 'process_node_id' => $study->process_node_id, 'sampling_slot_id' => $slots[0]->id,
            'started_at' => $slots[0]->planned_at->toIso8601String(), 'duration_ms' => 0,
        ])->assertStatus(409)->assertJsonPath('error.code', 'slot_taken');

        $ws = $this->getJson("/api/v1/studies/{$study->id}/analysis/sampling")->assertOk()->json('data');
        $this->assertSame(20, $ws['samples']);
        $this->assertEqualsWithDelta(0.5, $ws['shares']['productive']['p'], 1e-6);
        $this->assertEqualsWithDelta(0.2, $ws['shares']['support']['p'], 1e-6);
        $this->assertEqualsWithDelta(0.2, $ws['shares']['waiting']['p'], 1e-6);
        $this->assertEqualsWithDelta(0.1, $ws['shares']['idle']['p'], 1e-6);
        $this->assertEqualsWithDelta(0.7, $ws['utilisation']['p'], 1e-6);
        $this->assertLessThan(0.7, $ws['utilisation']['ci_low']);
        $this->assertSame(20, $ws['slots']['captured']);
        $this->assertGreaterThan(20, $ws['required_n'], '20 samples are far too few for ±5 %');

        $kpis = collect($this->getJson("/api/v1/studies/{$study->id}/kpis")->assertOk()->json('data'))->keyBy('definition.code');
        $this->assertEqualsWithDelta(50, $kpis['productive_share']['value'], 1e-6);
        $this->assertEqualsWithDelta(10, $kpis['idle_share']['value'], 1e-6);
        $this->assertEqualsWithDelta(70, $kpis['sampled_utilisation']['value'], 1e-6);
        $this->assertArrayNotHasKey('avg_cycle_time', $kpis->all());

        $this->getJson("/api/v1/studies/{$study->id}/analysis/time")->assertStatus(409)->assertJsonPath('error.code', 'analysis_not_applicable');
    }
}
