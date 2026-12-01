<?php

namespace Tests\Feature\StudyEngine;

use App\Modules\Engagement\Models\Study;
use App\Modules\Identity\Models\User;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsStudies;
use Tests\TestCase;

/**
 * Scenario E (healthcare): a patient-registration Process Study with swimlanes, a wait step,
 * a decision and a rework loop. Two patient cases with hand-checkable figures:
 *
 *   C1  token 60 · queue 300 (wait) · details 120 · insurance 90 · file 60      contiguous
 *       lead 630, processing 330, waiting 300, handoffs 4, rework 0
 *   C2  token 60 · queue 200 · details 120 · [20 s gap] · insurance 90 · fix 30 (rework)
 *       · insurance 80 (repeat) · file 60
 *       lead 660, processing 440, waiting 220, handoffs 6, rework 2
 */
class ProcessStudyTest extends TestCase
{
    use BuildsStudies;

    private Tenant $tenant;

    private User $admin;

    private array $ctx;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->tenant, $this->admin] = $this->makeTenant('clinic');
        // Template, library, org unit and project come from the helper; the process study itself is created through the API.
        $this->ctx = $this->industryStudy($this->tenant, $this->admin, 'healthcare', 'hc.outpatient.registration');
        $this->actingAsUser($this->admin);
    }

    private function createProcessStudy(): string
    {
        return $this->postJson('/api/v1/studies', [
            'project_id' => $this->ctx['project']->id, 'code' => 'PRS-1', 'name' => 'Patient registration process study',
            'method' => 'PROCESS_STUDY', 'org_unit_id' => $this->ctx['site']->id,
            'members' => [['user_id' => $this->admin->id, 'role' => 'lead']],
        ])->assertCreated()->assertJsonPath('data.method', 'process')->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.method_info.code', 'PROCESS_STUDY')->json('data.id');
    }

    /** @return array<string, string> step key → step id */
    private function drawMap(string $studyId): array
    {
        $mapId = $this->postJson('/api/v1/process-maps', ['study_id' => $studyId, 'name' => 'Registration (as-is)'])->assertCreated()->json('data.id');
        $graph = [
            'lanes' => [['key' => 'front', 'name' => 'Front desk', 'kind' => 'department'], ['key' => 'patient', 'name' => 'Patient', 'kind' => 'customer'], ['key' => 'billing', 'name' => 'Billing', 'kind' => 'department']],
            'steps' => [
                ['key' => 'start', 'type' => 'start', 'name' => 'Patient arrives', 'lane' => 'patient'],
                ['key' => 'token', 'type' => 'activity', 'code' => 'REG-01', 'name' => 'Issue token', 'lane' => 'front'],
                ['key' => 'queue', 'type' => 'wait', 'code' => 'REG-02', 'name' => 'Wait for counter', 'lane' => 'patient'],
                ['key' => 'details', 'type' => 'activity', 'code' => 'REG-03', 'name' => 'Capture details', 'lane' => 'front'],
                ['key' => 'insurance', 'type' => 'activity', 'code' => 'REG-04', 'name' => 'Verify insurance', 'lane' => 'billing'],
                ['key' => 'ok', 'type' => 'decision', 'name' => 'Documents complete?', 'lane' => 'billing'],
                ['key' => 'fix', 'type' => 'rework', 'code' => 'REG-04R', 'name' => 'Correct documents', 'lane' => 'front'],
                ['key' => 'file', 'type' => 'activity', 'code' => 'REG-05', 'name' => 'Create file', 'lane' => 'front'],
                ['key' => 'end', 'type' => 'end', 'name' => 'Routed to department', 'lane' => 'patient'],
            ],
            'flows' => [
                ['from' => 'start', 'to' => 'token'], ['from' => 'token', 'to' => 'queue'], ['from' => 'queue', 'to' => 'details'],
                ['from' => 'details', 'to' => 'insurance'], ['from' => 'insurance', 'to' => 'ok'],
                ['from' => 'ok', 'to' => 'file', 'label' => 'Yes'], ['from' => 'ok', 'to' => 'fix', 'label' => 'No', 'kind' => 'rework'],
                ['from' => 'fix', 'to' => 'insurance', 'kind' => 'rework'], ['from' => 'file', 'to' => 'end'],
            ],
        ];

        // Graph validation: a decision needs two branches; unreachable steps are refused.
        $bad = $graph;
        $bad['flows'] = array_values(array_filter($bad['flows'], fn ($f) => ! ($f['from'] === 'ok' && $f['to'] === 'fix')));
        $this->putJson("/api/v1/process-maps/{$mapId}", $bad)->assertStatus(409);
        $noEnd = $graph;
        $noEnd['steps'] = array_values(array_filter($noEnd['steps'], fn ($s) => $s['key'] !== 'end'));
        $noEnd['flows'] = array_values(array_filter($noEnd['flows'], fn ($f) => $f['to'] !== 'end'));
        $this->putJson("/api/v1/process-maps/{$mapId}", $noEnd)->assertStatus(409);

        $saved = $this->putJson("/api/v1/process-maps/{$mapId}", $graph)->assertOk();
        $this->assertCount(3, $saved->json('data.lanes'));
        $this->assertCount(9, $saved->json('data.steps'));
        $this->postJson("/api/v1/process-maps/{$mapId}/publish")->assertOk()->assertJsonPath('data.status', 'published');

        return collect($saved->json('data.steps'))->mapWithKeys(fn ($s) => [$s['key'] ?? $s['code'] ?? $s['name'] => $s['id']])->all()
            + collect($saved->json('data.steps'))->mapWithKeys(fn ($s) => [$s['name'] => $s['id']])->all();
    }

    private function capture(string $studyId, string $stepId, string $case, CarbonImmutable $at, int $seconds): void
    {
        $this->postJson("/api/v1/studies/{$studyId}/observations", [
            'client_uuid' => (string) Str::uuid(), 'process_map_step_id' => $stepId, 'case_ref' => $case,
            'started_at' => $at->toIso8601String(), 'ended_at' => $at->addSeconds($seconds)->toIso8601String(), 'duration_ms' => $seconds * 1000, 'submit' => true,
        ])->assertCreated();
    }

    public function test_process_study_lifecycle_capture_analysis_and_kpis(): void
    {
        $studyId = $this->createProcessStudy();

        // Cannot start without an observer and a published map.
        $this->postJson("/api/v1/studies/{$studyId}/transition", ['status' => 'planned'])->assertOk();
        $this->putJson("/api/v1/studies/{$studyId}/members", ['members' => [['user_id' => $this->admin->id, 'role' => 'lead'], ['user_id' => $this->admin->id, 'role' => 'observer']]])->assertStatus(422);
        $observer = $this->makeUser($this->tenant, 'consultant');
        $this->putJson("/api/v1/studies/{$studyId}/members", ['members' => [['user_id' => $this->admin->id, 'role' => 'lead'], ['user_id' => $observer->id, 'role' => 'observer']]])->assertOk();
        $this->postJson("/api/v1/studies/{$studyId}/transition", ['status' => 'in_progress'])->assertStatus(409)->assertJsonPath('error.code', 'no_process_map');

        $ids = $this->drawMap($studyId);
        $this->assertSame(['Issue token', 'Wait for counter', 'Capture details', 'Verify insurance', 'Documents complete?', 'Correct documents', 'Create file'],
            collect($this->getJson("/api/v1/studies/{$studyId}/elements")->assertOk()->json('data'))->pluck('name')->all(),
            'Start and end are not offered for capture.');
        $this->postJson("/api/v1/studies/{$studyId}/transition", ['status' => 'in_progress'])->assertOk()->assertJsonPath('data.status', 'in_progress');

        $t = CarbonImmutable::parse('2026-09-07 08:00:00', 'UTC');
        foreach ([['Issue token', 60], ['Wait for counter', 300], ['Capture details', 120], ['Verify insurance', 90], ['Create file', 60]] as [$step, $s]) {
            $this->capture($studyId, $ids[$step], 'C1', $t, $s);
            $t = $t->addSeconds($s);
        }
        $t = CarbonImmutable::parse('2026-09-07 09:00:00', 'UTC');
        foreach ([['Issue token', 60], ['Wait for counter', 200], ['Capture details', 120], ['gap', 20], ['Verify insurance', 90], ['Correct documents', 30], ['Verify insurance', 80], ['Create file', 60]] as [$step, $s]) {
            if ($step !== 'gap') {
                $this->capture($studyId, $ids[$step], 'C2', $t, $s);
            }
            $t = $t->addSeconds($s);
        }

        // A published map cannot drop a step that has observations.
        $map = $this->getJson("/api/v1/studies/{$studyId}/process-map")->assertOk()->json('data');
        $this->assertSame('published', $map['status']);
        $this->deleteJson("/api/v1/process-maps/{$map['id']}")->assertStatus(409)->assertJsonPath('error.code', 'map_in_use');

        $progress = $this->getJson("/api/v1/studies/{$studyId}/progress")->assertOk()->json('data');
        $this->assertSame(12, $progress['captured']);
        $this->assertSame(3, collect($progress['by_element'])->firstWhere('name', 'Verify insurance')['captured']);
        $this->assertSame($this->admin->name, $progress['by_observer'][0]['name']);

        $p = $this->getJson("/api/v1/studies/{$studyId}/analysis/process")->assertOk()->json('data');
        $this->assertSame(2, $p['cases']);
        $cases = collect($p['case_list'])->keyBy('case');
        $this->assertEquals([630, 330, 300, 4, 0], [$cases['C1']['lead_time_s'], $cases['C1']['processing_time_s'], $cases['C1']['waiting_time_s'], $cases['C1']['handoffs'], $cases['C1']['rework']]);
        $this->assertEquals([660, 440, 220, 20, 6, 2], [$cases['C2']['lead_time_s'], $cases['C2']['processing_time_s'], $cases['C2']['waiting_time_s'], $cases['C2']['untracked_gap_s'], $cases['C2']['handoffs'], $cases['C2']['rework']]);
        $this->assertEquals(645, $p['lead_time_s']['mean']);
        $this->assertEquals(round(770 / 1290, 4), $p['efficiency']);
        $this->assertSame('Wait for counter', $p['steps'][0]['element']['name'], 'The wait step dominates lead time.');
        $this->assertSame(['Front desk', 'Patient', 'Billing'], array_slice(array_column($p['lanes'], 'lane'), 0, 3));

        // Time-study analyses do not apply to a process study.
        $this->getJson("/api/v1/studies/{$studyId}/analysis/sample-size")->assertStatus(409)->assertJsonPath('error.code', 'analysis_not_applicable');
        $summary = $this->getJson("/api/v1/studies/{$studyId}/analysis/summary")->assertOk()->json('data');
        $this->assertSame('PROCESS_STUDY', $summary['methodology']['code'] ?? $summary['methodology']);

        $kpis = collect($this->getJson("/api/v1/studies/{$studyId}/kpis")->assertOk()->json('data'))->keyBy('definition.code');
        $this->assertEquals(645, $kpis['lead_time']['value']);
        $this->assertEquals(385, $kpis['processing_time']['value']);
        $this->assertEquals(260, $kpis['process_waiting_time']['value']);
        $this->assertEquals(5, $kpis['handoff_count']['value']);
        $this->assertEquals(1, $kpis['rework_count']['value']);
        $this->assertEquals(645, $kpis['registration_lead_time']['value']);
        $this->assertEqualsWithDelta(260 / 645 * 100, $kpis['patient_waiting_share']['value'], 0.01);
        $this->assertArrayNotHasKey('standard_time_total', $kpis->all(), 'Time-study KPIs do not apply to process studies.');

        // Without a template, the report uses the one the methodology declares.
        $run = $this->postJson("/api/v1/studies/{$studyId}/reports", ['format' => 'csv'])->assertStatus(202);
        $this->assertSame('process_study_report', $run->json('data.template.code'));

        // Lifecycle to sign-off and archive.
        foreach (['data_collection_complete', 'analysis', 'review', 'report_generation', 'completed', 'archived'] as $to) {
            $this->postJson("/api/v1/studies/{$studyId}/transition", ['status' => $to])->assertOk()->assertJsonPath('data.status', $to);
        }
        $this->assertNotNull($this->inTenant($this->tenant, fn () => Study::query()->find($studyId)->archived_at));
        $this->postJson("/api/v1/studies/{$studyId}/transition", ['status' => 'in_progress'])->assertStatus(409)->assertJsonPath('error.code', 'invalid_transition');
    }

    public function test_methodology_registry_lists_live_and_planned(): void
    {
        $all = collect($this->getJson('/api/v1/methodologies')->assertOk()->json('data'));
        $live = $all->where('status', 'live')->pluck('code')->sort()->values()->all();
        $this->assertSame(['LINE_BALANCING', 'MOTION_STUDY', 'OEE', 'PROCESS_STUDY', 'SMED', 'TIME_AND_MOTION', 'TIME_STUDY', 'WORK_SAMPLING'], $live);
        $this->assertGreaterThanOrEqual(20, $all->where('status', 'planned')->count());
        $this->assertNull($all->firstWhere('code', 'TAKT'), 'Takt is part of line balancing, not a methodology of its own.');
        $this->getJson('/api/v1/methodologies/process')->assertOk()->assertJsonPath('data.category', fn ($c) => is_string($c) && $c !== '');

        // A planned methodology is visible but cannot be selected.
        $planned = $all->firstWhere('status', 'planned');
        $this->postJson('/api/v1/studies', [
            'project_id' => $this->ctx['project']->id, 'code' => 'VSM-1', 'name' => 'Value stream', 'method' => $planned['code'], 'org_unit_id' => $this->ctx['site']->id,
        ])->assertStatus(409)->assertJsonPath('error.code', 'methodology_not_available');
        $this->postJson('/api/v1/studies', [
            'project_id' => $this->ctx['project']->id, 'code' => 'X-1', 'name' => 'Unknown', 'method' => 'astrology', 'org_unit_id' => $this->ctx['site']->id,
        ])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['method']]]);

        // Settings belong to the methodology: a sampling setting is refused on a process study.
        $this->postJson('/api/v1/studies', [
            'project_id' => $this->ctx['project']->id, 'code' => 'X-2', 'name' => 'Process', 'method' => 'process', 'org_unit_id' => $this->ctx['site']->id,
            'settings' => ['sampling_interval_minutes' => 10],
        ])->assertStatus(422);
    }
}
