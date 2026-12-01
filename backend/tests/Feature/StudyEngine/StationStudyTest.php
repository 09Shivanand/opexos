<?php

namespace Tests\Feature\StudyEngine;

use App\Modules\Engagement\Models\Study;
use App\Modules\Identity\Models\User;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Tests\Concerns\BuildsStudies;
use Tests\TestCase;

/**
 * Scenario D (automotive): door fitment at station 05, time & motion. The operator walks
 * 12 m to the rack for every door. Study-level rating 110 % and a fixed 5 s allowance.
 *
 *   pick 40 s (rack)  · position 20 · bolts 30 · torque 25 · gap 15 (station)  = 130 s/cycle
 *   standard(pick) = 40 × 1.10 + 5 = 49 s
 */
class StationStudyTest extends TestCase
{
    use BuildsStudies;

    private Tenant $tenant;

    private User $admin;

    private Study $study;

    private array $ctx;

    private string $rack;

    private string $station;

    private const CYCLE = ['T1-05-01' => 40, 'T1-05-02' => 20, 'T1-05-03' => 30, 'T1-05-04' => 25, 'T1-05-05' => 15];

    protected function setUp(): void
    {
        parent::setUp();
        [$this->tenant, $this->admin] = $this->makeTenant('autoplant');
        $this->ctx = $this->industryStudy($this->tenant, $this->admin, 'automotive', 'auto.assembly.door', 'time_motion', [
            'rating_method' => 'study_level', 'study_rating' => 110, 'allowance_method' => 'fixed_seconds', 'allowance_seconds' => 5,
        ]);
        $this->study = $this->ctx['study'];
        $this->addStudyMember($this->tenant, $this->study, $this->admin, 'lead');
        $this->actingAsUser($this->admin);

        $org = $this->ctx['org']->id;
        $this->rack = $this->postJson('/api/v1/locations', ['organization_id' => $org, 'org_unit_id' => $this->ctx['site']->id, 'code' => 'T1-RACK-05', 'name' => 'Door rack, station 05', 'kind' => 'storage'])->assertCreated()->json('data.id');
        $this->station = $this->postJson('/api/v1/locations', ['organization_id' => $org, 'org_unit_id' => $this->ctx['site']->id, 'code' => 'T1-ST-05', 'name' => 'Station 05', 'kind' => 'workstation'])->assertCreated()->json('data.id');
        $this->postJson('/api/v1/locations', ['organization_id' => $org, 'code' => 'T1-ST-05', 'name' => 'Duplicate'])->assertStatus(422);

        $t = CarbonImmutable::parse('2026-09-08 06:00:00', 'UTC');
        for ($c = 1; $c <= 5; $c++) {
            foreach (self::CYCLE as $code => $sec) {
                $extra = $code === 'T1-05-01'
                    ? ['location_id' => $this->rack, 'distance_m' => 12, 'material' => 'Front door LH']
                    : ['location_id' => $this->station];
                $this->observe($this->tenant, $this->study, $this->admin, $this->ctx['nodes'][$code], $sec, $t, $extra);
                $t = $t->addSeconds($sec);
            }
        }
    }

    public function test_rating_and_allowance_methods_location_distance_and_bottleneck(): void
    {
        $time = $this->getJson("/api/v1/studies/{$this->study->id}/analysis/time")->assertOk()->json('data');
        $pick = collect($time['elements'])->firstWhere('element.code', 'T1-05-01');
        $this->assertEqualsWithDelta(44.0, $pick['standard_time']['normal_s'], 1e-6);
        $this->assertEqualsWithDelta(49.0, $pick['standard_time']['standard_s'], 1e-6);
        $this->assertSame('study_level', $pick['standard_time']['rating_method']);
        $this->assertSame('fixed_seconds', $pick['standard_time']['allowance_method']);

        // Location context: filter, observation payload, distance in motion analysis and KPI.
        $rows = $this->getJson("/api/v1/studies/{$this->study->id}/observations?filter[location_id]={$this->rack}")->assertOk()->json('data');
        $this->assertCount(5, $rows);
        $this->assertSame('T1-RACK-05', $rows[0]['location']['code']);
        $this->assertEquals(12, $rows[0]['distance_m']);
        $this->assertSame('Front door LH', $rows[0]['material']);

        $motion = $this->getJson("/api/v1/studies/{$this->study->id}/analysis/motion")->assertOk()->json('data');
        $this->assertEqualsWithDelta(60.0, $motion['distance_m'], 1e-6);
        $this->assertEqualsWithDelta(12.0, $motion['distance_per_cycle_m'], 1e-6);
        $kpis = collect($this->getJson("/api/v1/studies/{$this->study->id}/kpis")->assertOk()->json('data'))->keyBy('definition.code');
        $this->assertEquals(12, $kpis['distance_per_cycle']['value']);
        $this->assertArrayNotHasKey('lead_time', $kpis->all(), 'process KPIs do not apply to a station time study');

        // The rack and the station are separate places, so the slowest step is a measured bottleneck.
        $b = $this->getJson("/api/v1/studies/{$this->study->id}/analysis/bottleneck")->assertOk()->json('data');
        $this->assertSame('T1-05-01', $b['measured'][0]['element']['code']);
        $this->assertSame('measured', $b['measured'][0]['basis']);
        $this->assertEqualsWithDelta(90.0, $b['measured'][0]['capacity_per_hour'], 1e-6);
        $this->assertNotNull($b['note'], 'without demand the screen explains how to test against demand');

        // With a demand of 90 doors per hour the pick step is 100 % utilised.
        $this->patchJson("/api/v1/studies/{$this->study->id}", ['settings' => ['rating_method' => 'study_level', 'study_rating' => 110, 'allowance_method' => 'fixed_seconds', 'allowance_seconds' => 5, 'demand_per_hour' => 90]])->assertOk();
        $b = $this->getJson("/api/v1/studies/{$this->study->id}/analysis/bottleneck")->assertOk()->json('data');
        $this->assertCount(1, $b['measured']);
        $this->assertEqualsWithDelta(1.0, $b['measured'][0]['utilisation'], 1e-6);
        $this->assertStringContainsString('100 % utilised', $b['measured'][0]['reason']);
        $this->assertNull($b['note']);

        // Location cannot be deleted while observations use it; a planned-only analysis is refused.
        $this->deleteJson("/api/v1/locations/{$this->rack}")->assertStatus(409);
        $this->getJson("/api/v1/studies/{$this->study->id}/analysis/process")->assertStatus(409)->assertJsonPath('error.code', 'analysis_not_applicable');
    }

    public function test_opportunity_estimates_and_site_dashboard(): void
    {
        $manager = $this->makeUser($this->tenant, 'project_manager');
        $finding = $this->postJson('/api/v1/findings', ['study_id' => $this->study->id, 'title' => 'Walking to the door rack', 'description' => 'Every door needs a 12 m walk to the rack.', 'confidence' => 'high', 'root_cause_status' => 'hypothesis'])
            ->assertCreated()->assertJsonPath('data.confidence', 'high')->json('data.id');
        $this->postJson("/api/v1/findings/{$finding}/evidence", ['type' => 'metric', 'metric_key' => 'time:elements[T1-05-01].stats.mean_s'])->assertCreated();

        $opp = $this->postJson("/api/v1/findings/{$finding}/opportunities", [
            'title' => 'Line-side door presentation', 'method' => 'labour', 'currency' => 'EUR',
            'inputs' => ['time_saved_s' => 10, 'occurrences_per_year' => 100000, 'labour_cost_per_hour' => 36],
        ])->assertCreated();
        $this->assertEquals(10000, $opp->json('data.estimated_value'));
        $this->assertSame('EUR/year', $opp->json('data.value_unit'));
        $this->assertStringContainsString('not a realised saving', $opp->json('data.label'));
        $this->postJson("/api/v1/findings/{$finding}/opportunities", ['title' => 'x', 'method' => 'labour', 'inputs' => ['time_saved_s' => -1, 'occurrences_per_year' => 1, 'labour_cost_per_hour' => 1]])
            ->assertStatus(422);
        $this->postJson("/api/v1/findings/{$finding}/opportunities", ['title' => 'Custom', 'method' => 'custom', 'inputs' => ['value' => 500]])->assertStatus(422);
        $time = $this->postJson("/api/v1/findings/{$finding}/opportunities", ['title' => 'Hours released', 'method' => 'time', 'time_saved_metric_key' => 'time:elements[T1-05-01].stats.mean_s', 'inputs' => ['occurrences_per_year' => 90]])
            ->assertCreated();
        $this->assertEquals(1, $time->json('data.estimated_value'), '40 s × 90 ÷ 3600 = 1 hour/year, taken from the analysis');

        // The site dashboard shows opportunities only once the finding is approved.
        $site = $this->getJson("/api/v1/dashboards/sites/{$this->ctx['site']->id}")->assertOk();
        $this->assertSame([], $site->json('data.opportunities.totals'));
        $this->assertEquals(1, $site->json('data.studies.by_methodology.time_motion'));
        $this->postJson("/api/v1/findings/{$finding}/submit")->assertOk();
        $this->actingAsUser($manager)->postJson("/api/v1/findings/{$finding}/review", ['decision' => 'approve'])->assertOk();

        $site = $this->actingAsUser($this->admin)->getJson("/api/v1/dashboards/sites/{$this->ctx['site']->id}")->assertOk();
        $totals = collect($site->json('data.opportunities.totals'))->keyBy('method');
        $this->assertEquals(10000, $totals['labour']['estimated']);
        $this->assertSame('EUR', $totals['labour']['unit']);
        $this->assertStringContainsString('not a realised saving', $site->json('data.opportunities.label'));

        $viewer = $this->makeUser($this->tenant, 'customer_viewer');
        $other = $this->makeTenant('otherco')[1];
        $this->actingAsUser($other)->getJson("/api/v1/dashboards/sites/{$this->ctx['site']->id}")->assertNotFound();
        $this->actingAsUser($viewer)->getJson("/api/v1/dashboards/sites/{$this->ctx['site']->id}")->assertOk()
            ->assertJsonPath('data.highlights', []);
    }

    public function test_running_roles_manage_the_study_and_observers_do_not(): void
    {
        $analyst = $this->makeUser($this->tenant, 'consultant');
        $observer = $this->makeUser($this->tenant, 'consultant');
        $this->addStudyMember($this->tenant, $this->study, $analyst, 'analyst');
        $this->addStudyMember($this->tenant, $this->study, $observer, 'observer');

        $this->actingAsUser($observer)->patchJson("/api/v1/studies/{$this->study->id}", ['objective' => 'Changed by observer'])->assertForbidden();
        $this->actingAsUser($analyst)->patchJson("/api/v1/studies/{$this->study->id}", ['objective' => 'Agreed with the line lead'])->assertOk()
            ->assertJsonPath('data.objective', 'Agreed with the line lead');
    }
}
