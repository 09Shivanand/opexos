<?php

namespace Database\Seeders\Demo;

use App\Modules\Configuration\Actions\ApplyIndustryTemplate;
use App\Modules\Configuration\Models\ClassificationScheme;
use App\Modules\Configuration\Models\ClassificationValue;
use App\Modules\Configuration\Services\TemplateRegistry;
use App\Modules\Identity\Models\User;
use App\Modules\Observation\Models\SamplingSlot;
use App\Modules\Organization\Models\OrgUnit;
use App\Modules\Process\Models\ProcessNode;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * SYNTHETIC demo scenarios A–E. Every record is created through the public API (DemoApi) as
 * the person who would do it in real life: the observer captures, the consultant analyses
 * and drafts, the project manager reviews and approves. Figures are pseudo-random but
 * seeded per workspace, so every install shows the same story.
 */
final class Scenarios
{
    private DemoApi $api;

    /** @var array<string, User> pm, consultant, observer, sme, viewer, executive, admin */
    private array $p;

    private string $org;

    private string $versionId;

    /** @var array<string, User> action id → owner */
    private array $owners = [];

    public function __construct(private readonly Tenant $tenant, array $people, string $organizationId)
    {
        $this->api = new DemoApi($tenant);
        $this->p = $people;
        $this->org = $organizationId;
        mt_srand(crc32($tenant->slug));
    }

    public function run(string $scenario, string $industry): void
    {
        $this->applyTemplate($industry);
        $this->api->as($this->p['admin'])->patch('workspace/ai', ['enabled' => true]);

        $steps = match ($scenario) {
            'A' => [$this->chemicalFiltration(...)],
            'B' => [$this->pharmaCompressionActivity(...), $this->pharmaPressChangeover(...)],
            'C' => [$this->paperReelChange(...)],
            'D' => [$this->automotiveStation(...), $this->automotiveLineBalance(...), $this->automotivePressOee(...)],
            'E' => [$this->healthcareRegistration(...)],
        };
        foreach ($steps as $step) {
            $step();
        }
        $this->api->revokeTokens();
    }

    // ---- A · Chemical — Batch Filtration Time Study ---------------------------------------

    private function chemicalFiltration(): void
    {
        $nodes = $this->importLibrary(['chem.filtration.change']);
        $shifts = $this->shifts();
        $ops = $this->operators(['OP-101', 'OP-102', 'OP-103', 'OP-104']);
        $batches = [];
        foreach (['B-2409-01', 'B-2409-02', 'B-2409-03'] as $i => $no) {
            $batches[] = $this->api->as($this->p['admin'])->post('batches', ['organization_id' => $this->org, 'org_unit_id' => $this->unit('FILT'), 'batch_no' => $no, 'product' => 'Intermediate X-200', 'campaign' => 'C-24', 'stage' => 'Filtration', 'status' => 'completed'])['id'];
        }
        $project = $this->project('OPX-CHEM-01', 'Filtration cycle-time reduction', 'FILT', 'Reduce filtration turnaround between batches without adding people.');
        $study = $this->study($project, [
            'code' => 'TS-FLT-01', 'name' => 'Batch Filtration Time Study', 'method' => 'TIME_STUDY', 'org_unit_id' => $this->unit('FILT'), 'process_node_id' => $nodes['FLT-CHG'],
            'objective' => 'Establish standard time for the filter cloth change and find the delays between batches.',
            'scope' => 'Filter change on Nutsche filter NF-2, three batches of Intermediate X-200, shifts A and B.',
            'settings' => ['rating_method' => 'per_observation', 'allowance_method' => 'percent', 'allowance_percent' => 12, 'accuracy_target' => 0.05],
            'planned_observation_count' => 84, 'batch_ids' => $batches,
        ]);
        $this->start($study);

        $base = ['FLT-CHG-01' => 240, 'FLT-CHG-02' => 180, 'FLT-CHG-03' => 420, 'FLT-CHG-04' => 300, 'FLT-CHG-05' => 360, 'FLT-CHG-06' => 300, 'FLT-CHG-07' => 150];
        $permit = $this->classValue('delay_reason', 'permit');
        $items = [];
        $day = CarbonImmutable::parse('2026-09-14 06:30:00', 'Asia/Kolkata');
        foreach ($batches as $b => $batchId) {
            foreach ([['A', 0], ['B', 8]] as [$shift, $hour]) {
                for ($rep = 0; $rep < 2; $rep++) {
                    $t = $day->addDays($b)->addHours($hour + 3 * $rep);
                    $op = $ops[($b + ($shift === 'B' ? 2 : 0) + $rep) % 4];
                    foreach ($base as $code => $sec) {
                        $d = $this->vary($sec, 0.08);
                        $extra = ['batch_id' => $batchId, 'shift_id' => $shifts[$shift], 'operator_id' => $op, 'performance_rating' => $this->pick([95, 100, 100, 105, 110])];
                        if ($code === 'FLT-CHG-04' && $shift === 'B') {
                            $d = $this->vary(540, 0.15);
                            $extra['notes'] = 'Cloth not at the filter — fetched from the central store.';
                        }
                        if ($code === 'FLT-CHG-01' && $rep === 0 && $b === 1) {
                            $d += 420;
                            $extra['classifications'] = [$permit];
                            $extra['notes'] = 'Waited for the line-break permit.';
                        }
                        $items[] = $this->obs($nodes[$code], $t, $d, $extra);
                        $t = $t->addSeconds($d + mt_rand(5, 25));
                    }
                }
            }
        }
        $this->capture($study, $items);
        $this->toAnalysis($study);

        $f1 = $this->finding($study, 'Filter cloth fetch takes almost twice as long on shift B', 'On shift B the new cloth is not staged at the filter and is collected from the central store, adding several minutes to every change.',
            ['time:elements[FLT-CHG-04].stats.mean_s', 'time:elements[FLT-CHG-04].stats.cv'], 'waiting', 'high', 'high', 'confirmed', 'Cloth kits are only staged by the day shift.');
        $r1 = $this->recommendation($f1, 'Stage a filter-cloth kit at the filter before every batch', 'A kit trolley with cloth, gaskets and tools prepared during the previous batch removes the store trip on both shifts.', 'point_of_use', 'low', 1);
        $a1 = $this->action($r1, 'Build and label cloth-kit trolley for NF-2', $this->p['sme'], '2026-10-10', 1);
        $this->action($r1, 'Add kit check to the batch start checklist', $this->p['sme'], '2026-10-20', 2, ['in_progress']);
        $this->progressAction($a1, ['in_progress', 'completed'], validate: true);
        $this->opportunity($f1, 'Store trip removed from shift B changes', 'labour', ['time_saved_s' => 240, 'occurrences_per_year' => 650, 'labour_cost_per_hour' => 18], 'USD');
        $this->finding($study, 'Cake removal is the largest element of the filter change', 'Removing the cake and spent cloth takes about a quarter of the change time and varies with the operator.',
            ['time:elements[FLT-CHG-03].stats.mean_s'], 'productivity', 'medium', 'medium', 'hypothesis', null, approve: false);
        $this->api->as($this->p['consultant'])->post("studies/{$study}/ai/patterns", [], 202);
        $this->transition($study, ['review'], $this->p['pm']);

        $this->chemicalConcurrentStudies($nodes, $shifts, $ops);
    }

    /**
     * §77: three studies of one engagement running at the same time on the same shift —
     * Study A (Batch 101, Observer 1), Study B (Batch 102, Observer 2) and Study C (QA,
     * Observer 3). Each observer captures only their own study; cycles are numbered per
     * observer, and the consultant sees all three progressing side by side.
     *
     * @param  array<string, string>  $nodes
     * @param  array<string, string>  $shifts
     * @param  list<string>  $ops
     */
    private function chemicalConcurrentStudies(array $nodes, array $shifts, array $ops): void
    {
        $roleId = collect($this->api->as($this->p['admin'])->get('roles'))->firstWhere('key', 'observer')['id'];
        $observer = function (string $local, string $name, string $title) use ($roleId): User {
            $id = $this->api->as($this->p['admin'])->post('users', [
                'name' => $name, 'email' => "{$local}@{$this->tenant->slug}.demo", 'password' => (string) env('DEMO_PASSWORD', 'OpExOS-Demo-2026'),
                'job_title' => $title, 'roles' => [['role_id' => $roleId]],
            ])['id'];

            return app(TenantContext::class)->runAs($this->tenant, fn () => User::query()->findOrFail($id));
        };
        $o2 = $observer('observer2', 'Sanjay Kulkarni', 'Industrial engineer (observer)');
        $o3 = $observer('observer3', 'Meera Pillai', 'QA officer (observer)');

        $b101 = $this->api->as($this->p['admin'])->post('batches', ['organization_id' => $this->org, 'org_unit_id' => $this->unit('FILT'), 'batch_no' => 'B-101', 'product' => 'Intermediate X-200', 'campaign' => 'C-25', 'stage' => 'Filtration', 'status' => 'in_progress'])['id'];
        $b102 = $this->api->post('batches', ['organization_id' => $this->org, 'org_unit_id' => $this->unit('FILT'), 'batch_no' => 'B-102', 'product' => 'Intermediate X-200', 'campaign' => 'C-25', 'stage' => 'Filtration', 'status' => 'in_progress'])['id'];

        // QA's part of the filter change is not in the industry library: the consultant adds it.
        // Same levels as the filter change and its elements, wherever the library places them.
        $change = $this->api->as($this->p['consultant'])->get('process-nodes/'.$nodes['FLT-CHG']);
        $element = $this->api->get('process-nodes/'.$nodes['FLT-CHG-01']);
        $parent = $change['parent_id'];
        $vc = fn (string $code) => $this->classValue('value_class', $code)['value_id'];
        $qa = $this->api->post('process-nodes', ['organization_id' => $this->org, 'parent_id' => $parent, 'level_type_id' => $change['level_type_id'], 'code' => 'FLT-QA', 'name' => 'QA release of the filter', 'org_unit_id' => $this->unit('QC'),
            'description' => 'QA checks after a filter change before the next batch may be filtered.'])['id'];
        $qaSteps = [];
        foreach ([['FLT-QA-01', 'Collect filtrate clarity sample', 'bva'], ['FLT-QA-02', 'Walk sample to QC lab', 'nva'], ['FLT-QA-03', 'Wait for lab result', 'nva'], ['FLT-QA-04', 'Review result and release filter', 'bva']] as $i => [$code, $name, $value]) {
            $qaSteps[$code] = $this->api->post('process-nodes', ['organization_id' => $this->org, 'parent_id' => $qa, 'level_type_id' => $element['level_type_id'], 'code' => $code, 'name' => $name, 'sort_order' => $i, 'default_value_class_value_id' => $vc($value)])['id'];
        }

        $project = $this->project('OPX-CHEM-02', 'Filter change — concurrent study', 'FILT', 'Observe two batches and the QA release at the same time to separate process time from waiting on QA.');
        $common = ['org_unit_id' => $this->unit('FILT'), 'starts_on' => '2026-10-05', 'ends_on' => '2026-10-09',
            'settings' => ['rating_method' => 'per_observation', 'allowance_method' => 'percent', 'allowance_percent' => 12]];
        $a = $this->study($project, $common + ['code' => 'FCS-A', 'name' => 'Study A — Batch 101 filter change', 'method' => 'TIME_AND_MOTION', 'process_node_id' => $nodes['FLT-CHG'], 'batch_ids' => [$b101], 'planned_observation_count' => 42,
            'objective' => 'Time the filter change on Batch 101.', 'scope' => 'Nutsche filter NF-2, Batch 101, shift A.'], $this->p['observer']);
        $b = $this->study($project, $common + ['code' => 'FCS-B', 'name' => 'Study B — Batch 102 filter change', 'method' => 'TIME_AND_MOTION', 'process_node_id' => $nodes['FLT-CHG'], 'batch_ids' => [$b102], 'planned_observation_count' => 42,
            'objective' => 'Time the filter change on Batch 102 in parallel with Study A.', 'scope' => 'Nutsche filter NF-3, Batch 102, shift A.'], $o2);
        $c = $this->study($project, ['org_unit_id' => $this->unit('QC')] + $common + ['code' => 'FCS-C', 'name' => 'Study C — QA release during filter change', 'method' => 'TIME_AND_MOTION', 'process_node_id' => $qa, 'batch_ids' => [$b101, $b102], 'planned_observation_count' => 32,
            'objective' => 'Measure how long the next batch waits for QA release after each filter change.', 'scope' => 'QA officer, both batches, sample to release.'], $o3);
        foreach ([$a, $b, $c] as $s) {
            $this->start($s);
        }

        // One morning, the same clock for all three studies.
        $base = ['FLT-CHG-01' => 240, 'FLT-CHG-02' => 180, 'FLT-CHG-03' => 420, 'FLT-CHG-04' => 300, 'FLT-CHG-05' => 360, 'FLT-CHG-06' => 300, 'FLT-CHG-07' => 150];
        $morning = CarbonImmutable::parse('2026-10-05 07:00:00', 'Asia/Kolkata');
        $wait = $this->classValue('motion', 'wait');
        $walk = $this->classValue('motion', 'walk');
        $qcResult = $this->classValue('delay_reason', 'qc_result');
        $changes = function (string $batch, CarbonImmutable $start, int $cycles, array $opPair) use ($base, $nodes, $shifts) {
            $items = [];
            $t = $start;
            for ($c = 0; $c < $cycles; $c++) {
                foreach ($base as $code => $sec) {
                    $d = $this->vary($sec, 0.1);
                    $items[] = $this->obs($nodes[$code], $t, $d, ['batch_id' => $batch, 'shift_id' => $shifts['A'], 'operator_id' => $opPair[$c % 2], 'performance_rating' => $this->pick([95, 100, 105])]);
                    $t = $t->addSeconds($d + mt_rand(5, 20));
                }
                $t = $t->addMinutes(35);   // filtration run between changes, then the QA release
            }

            return [$items, $t];
        };
        [$itemsA] = $changes($b101, $morning, 3, [$ops[0], $ops[1]]);
        [$itemsB] = $changes($b102, $morning->addMinutes(12), 2, [$ops[2], $ops[3]]);
        $this->capture($a, $itemsA, $this->p['observer']);
        $this->capture($b, $itemsB, $o2);

        // QA follows both batches: a release after every finished change, waiting on the lab.
        $qaItems = [];
        $t = $morning->addMinutes(36);
        foreach ([[$b101, 0], [$b102, 0], [$b101, 1], [$b102, 1]] as [$batch, $round]) {
            foreach (['FLT-QA-01' => 120, 'FLT-QA-02' => 240, 'FLT-QA-03' => 1500, 'FLT-QA-04' => 300] as $code => $sec) {
                $d = $this->vary($sec, $code === 'FLT-QA-03' ? 0.3 : 0.1);
                $extra = ['batch_id' => $batch, 'shift_id' => $shifts['A']];
                if ($code === 'FLT-QA-02') {
                    $extra['classifications'] = [$walk];
                    $extra['distance_m'] = 180;
                }
                if ($code === 'FLT-QA-03') {
                    $extra['classifications'] = [$wait, $qcResult];
                    $extra['notes'] = $round === 0 ? 'Lab running the morning release queue first.' : 'Result back; release signed at the QC office.';
                }
                $qaItems[] = $this->obs($qaSteps[$code], $t, $d, $extra);
                $t = $t->addSeconds($d + mt_rand(10, 40));
            }
            $t = $t->addMinutes(8);
        }
        $this->capture($c, $qaItems, $o3);
    }

    // ---- B · Pharma — Tablet Compression Activity Study -----------------------------------

    private function pharmaCompressionActivity(): void
    {
        $nodes = $this->importLibrary(['osd.compression.run']);
        $shifts = $this->shifts();
        $ops = $this->operators(['OP-201', 'OP-202', 'OP-203']);
        $project = $this->project('OPX-OSD-01', 'Compression room productivity', 'CP-201', 'Understand how compression operators spend the shift.');
        $study = $this->study($project, [
            'code' => 'WS-CMP-01', 'name' => 'Tablet Compression Activity Study', 'method' => 'WORK_SAMPLING', 'org_unit_id' => $this->unit('CP-201'), 'process_node_id' => $nodes['CMP-RUN'],
            'objective' => 'Measure the share of productive, support, waiting and idle time of compression operators.',
            'scope' => 'Compression Room 201, two operators on the day shift, two consecutive days.',
            'settings' => ['sampling_interval_seconds' => 300, 'randomised' => true, 'accuracy_target' => 0.05],
            'planned_observation_count' => 192,
        ]);
        $this->start($study);

        $weights = ['working' => 44, 'documenting' => 13, 'walking' => 6, 'waiting' => 19, 'talking' => 5, 'searching' => 5, 'idle' => 8];
        $notes = ['waiting' => ['Waiting for IPC result', 'Waiting for QA line clearance', 'Waiting for change parts'], 'documenting' => ['Batch record entry'], 'searching' => ['Looking for punch set tray']];
        foreach (['2026-09-15', '2026-09-16'] as $date) {
            $start = CarbonImmutable::parse("{$date} 06:00:00", 'Asia/Kolkata');
            $plan = $this->api->as($this->p['consultant'])->post("studies/{$study}/sampling-plan", ['window_start' => $start->toIso8601String(), 'window_end' => $start->addHours(8)->toIso8601String(), 'randomised' => true]);
            $slots = app(TenantContext::class)->runAs($this->tenant, fn () => SamplingSlot::query()->where('plan_id', $plan['id'])->orderBy('planned_at')->get(['id', 'planned_at']));
            $items = [];
            foreach ($slots as $i => $slot) {
                if (mt_rand(1, 100) <= 4) {
                    continue; // a few slots missed, as in real life
                }
                $cat = $this->weighted($weights);
                $items[] = $this->obs($nodes['CMP-RUN'], CarbonImmutable::parse($slot->planned_at), 0, [
                    'sampling_slot_id' => $slot->id, 'operator_id' => $ops[$i % 2], 'shift_id' => $shifts['A'],
                    'classifications' => [$this->classValue('sampling_category', $cat)],
                    'notes' => isset($notes[$cat]) ? $this->pick($notes[$cat]) : null,
                ]);
            }
            $this->capture($study, $items);
        }
        $this->toAnalysis($study);

        $f1 = $this->finding($study, 'Potential observation for review: operators wait for in-process control results', 'About a fifth of sampled operator time is waiting, mostly for IPC results and QA clearance. Potential observation for review by QA before any change to the control sequence.',
            ['sampling:shares.waiting.p', 'sampling:utilisation.p'], 'waiting', 'high', 'medium', 'investigating', null);
        $r1 = $this->recommendation($f1, 'Evaluate an at-line IPC tester next to the press', 'Testing weight and hardness at the press would shorten the wait for laboratory results; any change must go through change control and QA review.', 'rearrange', 'medium', 2);
        $this->action($r1, 'Prepare change-control request for at-line IPC evaluation', $this->p['pm'], '2026-11-15', 2, ['assigned']);
        $this->action($r1, 'Collect IPC turnaround times for four weeks', $this->p['sme'], '2026-10-30', 2, ['in_progress']);
        $this->opportunity($f1, 'Operator hours released from IPC waiting', 'time', ['time_saved_s' => 1500, 'occurrences_per_year' => 600]);
        $this->transition($study, ['review'], $this->p['pm']);
    }

    // ---- C · Paper — Reel Change Time Study -----------------------------------------------

    private function paperReelChange(): void
    {
        $nodes = $this->importLibrary(['pp.pm.reel_change']);
        $shifts = $this->shifts();
        $ops = $this->operators(['OP-301', 'OP-302']);
        $project = $this->project('OPX-PM1-01', 'Paper machine 1 reel-change improvement', 'PM1-REEL', 'Shorten reel change and the crane-related waits around it.');
        $study = $this->study($project, [
            'code' => 'TS-RC-01', 'name' => 'Reel Change Time Study', 'method' => 'TIME_AND_MOTION', 'org_unit_id' => $this->unit('PM1-REEL'), 'process_node_id' => $nodes['RC'],
            'objective' => 'Standard time for the reel change, waiting and crane dependency.',
            'scope' => 'PM1 reel area, ten reel changes over two shifts.',
            'settings' => ['rating_method' => 'per_observation', 'allowance_method' => 'percent', 'allowance_percent' => 12],
            'planned_observation_count' => 70,
        ]);
        $this->start($study);

        $base = ['RC-01' => 60, 'RC-02' => 90, 'RC-03' => 120, 'RC-04' => 80, 'RC-05' => 100, 'RC-06' => 70, 'RC-07' => 80];
        $wait = $this->classValue('motion', 'wait');
        $crane = $this->classValue('delay_reason', 'crane');
        $items = [];
        $t = CarbonImmutable::parse('2026-09-17 06:10:00', 'Europe/Helsinki');
        for ($c = 1; $c <= 10; $c++) {
            $shift = $c <= 5 ? 'A' : 'B';
            foreach ($base as $code => $sec) {
                $d = $this->vary($sec, 0.06);
                $extra = ['operator_id' => $ops[$c % 2], 'shift_id' => $shifts[$shift], 'performance_rating' => $this->pick([95, 100, 105])];
                if ($code === 'RC-02' && in_array($c, [2, 4, 7, 9], true)) {
                    $d += $this->vary(110, 0.2);
                    $extra['classifications'] = [$wait, $crane];
                    $extra['notes'] = 'Crane busy at the winder.';
                }
                $items[] = $this->obs($nodes[$code], $t, $d, $extra);
                $t = $t->addSeconds($d + mt_rand(2, 8));
            }
            $t = $t->addMinutes(48);
        }
        $this->capture($study, $items);
        $this->toAnalysis($study);

        $f1 = $this->finding($study, 'Crane availability delays empty-spool positioning', 'In four of ten reel changes the crane was busy at the winder, adding about two minutes of waiting each time.',
            ['delays:reasons[crane].time_s', 'time:elements[RC-02].stats.mean_s'], 'waiting', 'high', 'high', 'confirmed', 'Crane priority between reel and winder is not agreed.');
        $r1 = $this->recommendation($f1, 'Reserve the crane two minutes before turn-up', 'A crane-priority rule triggered by the reel-change countdown keeps the crane free when the spool is needed.', 'scheduling', 'low', 1);
        $a1 = $this->action($r1, 'Agree crane priority rule with the winder crew', $this->p['sme'], '2026-10-05', 1);
        $this->progressAction($a1, ['in_progress', 'completed']);
        $this->api->as($this->p['pm'])->post("actions/{$a1}/benefits", ['description' => 'Reel change time', 'baseline' => 650, 'target' => 610, 'unit' => 's', 'annual_value' => 42000, 'currency' => 'EUR']);
        $this->progressAction($a1, [], validate: true);
        $this->opportunity($f1, 'Crane wait removed from reel changes', 'capacity', ['extra_units_per_year' => 120, 'margin_per_unit' => 350], 'EUR');

        // AI: deterministic fake provider, reviewed by a person before anything is used.
        $this->api->as($this->p['consultant'])->post("studies/{$study}/ai/patterns", [], 202);
        $this->api->as($this->p['consultant'])->post("studies/{$study}/ai/narratives", ['sections' => ['executive_summary', 'conclusion']], 202);
        foreach ($this->api->as($this->p['consultant'])->get("studies/{$study}/narratives") ?? [] as $n) {
            if ($n['id'] !== null && ($n['status'] ?? null) !== 'approved') {
                $this->api->as($this->p['pm'])->post("report-narratives/{$n['id']}/approve");
            }
        }
        $this->transition($study, ['review', 'report_generation', 'completed'], $this->p['pm']);
        $this->api->as($this->p['consultant'])->post("studies/{$study}/reports", ['template' => 'study_report', 'format' => 'pdf'], 202);
    }

    // ---- D · Automotive — Assembly Station Time Study ------------------------------------

    private function automotiveStation(): void
    {
        $nodes = $this->importLibrary(['auto.assembly.door']);
        $shifts = $this->shifts();
        $ops = $this->operators(['OP-401', 'OP-402']);
        $rack = $this->api->as($this->p['admin'])->post('locations', ['organization_id' => $this->org, 'org_unit_id' => $this->unit('T1-ST05'), 'code' => 'T1-RACK-05', 'name' => 'Door rack, station 05', 'kind' => 'storage'])['id'];
        $station = $this->api->as($this->p['admin'])->post('locations', ['organization_id' => $this->org, 'org_unit_id' => $this->unit('T1-ST05'), 'code' => 'T1-ST-05', 'name' => 'Station 05 work zone', 'kind' => 'workstation'])['id'];
        $project = $this->project('OPX-TRIM-01', 'Trim line 1 balancing', 'T1-ST05', 'Bring station 05 inside takt and cut walking.');
        $study = $this->study($project, [
            'code' => 'TS-T105-01', 'name' => 'Assembly Station Time Study', 'method' => 'TIME_AND_MOTION', 'org_unit_id' => $this->unit('T1-ST05'), 'process_node_id' => $nodes['T1-05'],
            'objective' => 'Measure station 05 against takt and quantify walking to the door rack.',
            'scope' => 'Front-door fitment, model M3 and M3 Sport, two operators.',
            'settings' => ['rating_method' => 'study_level', 'study_rating' => 105, 'allowance_method' => 'percent', 'allowance_percent' => 15, 'demand_per_hour' => 52],
            'planned_observation_count' => 75,
        ]);
        $this->start($study);

        $base = ['T1-05-01' => 18, 'T1-05-02' => 14, 'T1-05-03' => 16, 'T1-05-04' => 12, 'T1-05-05' => 9];
        $walk = $this->classValue('motion', 'walk');
        $items = [];
        $t = CarbonImmutable::parse('2026-09-18 07:02:00', 'Europe/Berlin');
        for ($c = 1; $c <= 15; $c++) {
            foreach ($base as $code => $sec) {
                $d = $this->vary($sec, 0.1);
                $extra = ['operator_id' => $ops[$c % 2], 'shift_id' => $shifts['A'], 'location_id' => $station];
                if ($code === 'T1-05-01') {
                    $extra = ['location_id' => $rack, 'distance_m' => $this->pick([8.5, 9, 9, 9.5]), 'material' => $c % 3 ? 'Front door LH — M3' : 'Front door LH — M3 Sport', 'classifications' => [$walk]] + $extra;
                }
                $items[] = $this->obs($nodes[$code], $t, $d, $extra);
                $t = $t->addSeconds($d + 1);
            }
            $t = $t->addSeconds(mt_rand(5, 12));
        }
        $this->capture($study, $items);
        $this->toAnalysis($study);

        $f1 = $this->finding($study, 'Operators walk about 9 m to the door rack for every vehicle', 'The rack sits outside the work zone; the pick element is the longest of the station and pure walking.',
            ['motion:distance_per_cycle_m', 'time:elements[T1-05-01].stats.mean_s', 'bottleneck:measured[0].capacity_per_hour'], 'waste', 'medium', 'high', 'confirmed', 'Rack position fixed by the old layout.');
        $r1 = $this->recommendation($f1, 'Present doors line-side on a sequenced dolly', 'A dolly moving with the line removes the walk and the search between M3 and M3 Sport doors.', 'point_of_use', 'medium', 1);
        $this->action($r1, 'Trial sequenced door dolly on station 05', $this->p['sme'], '2026-10-28', 1, ['assigned', 'in_progress']);
        $a2 = $this->action($r1, 'Move rack inside the work zone (interim)', $this->p['sme'], '2026-09-30', 2);
        $this->progressAction($a2, ['in_progress', 'blocked'], note: 'Waiting for the floor marking crew.');
        $this->opportunity($f1, 'Walking removed at station 05', 'labour', ['time_saved_s' => 10, 'occurrences_per_year' => 220000, 'labour_cost_per_hour' => 38], 'EUR');
        $this->transition($study, ['review'], $this->p['pm']);
    }

    // ---- B2 · Pharma — SMED on the tablet-press changeover --------------------------------

    private function pharmaPressChangeover(): void
    {
        $nodes = $this->importLibrary(['osd.compression.setup']);
        $shifts = $this->shifts();
        $ops = $this->operators(['OP-211', 'OP-212']);
        $project = $this->project('OPX-OSD-02', 'Compression changeover reduction', 'CP-202', 'Cut the time the press stands still between products.');
        $study = $this->study($project, [
            'code' => 'SMED-CMP-01', 'name' => 'Tablet Press Changeover (SMED)', 'method' => 'SMED', 'org_unit_id' => $this->unit('CP-202'), 'process_node_id' => $nodes['CMP-SET'],
            'objective' => 'Separate internal and external setup work on the press changeover and plan the conversion.',
            'scope' => 'Product-to-product changeovers on press 2 in Compression Room 202, day shift, one week.',
            'settings' => ['changeovers_per_year' => 320, 'downtime_cost_per_hour' => 420],
            'planned_observation_count' => 36,
        ]);
        $this->start($study);

        // Six changeovers, each one cycle: clearance, parts, tooling, weight/hardness, first-off IPC, QA release.
        $base = ['CMP-SET-01' => 840, 'CMP-SET-02' => 1260, 'CMP-SET-03' => 2280, 'CMP-SET-04' => 1500, 'CMP-SET-05' => 1080, 'CMP-SET-06' => 780];
        $items = [];
        foreach (['2026-09-21', '2026-09-22', '2026-09-23', '2026-09-24', '2026-09-25', '2026-09-26'] as $c => $date) {
            $t = CarbonImmutable::parse("{$date} 09:30:00", 'Asia/Kolkata');
            foreach ($base as $code => $sec) {
                $d = $this->vary($sec, $code === 'CMP-SET-02' ? 0.3 : 0.12);
                $items[] = $this->obs($nodes[$code], $t, $d, ['cycle_no' => $c + 1, 'operator_id' => $ops[$c % 2], 'shift_id' => $shifts['A'],
                    'notes' => $code === 'CMP-SET-02' && $c % 2 ? 'Punch set not in the tooling store; fetched from the tool room' : null]);
                $t = $t->addSeconds($d + mt_rand(20, 90));
            }
        }
        $this->capture($study, $items);

        // The SMED workshop: classify every element and plan the conversion.
        $key = fn (string $code) => 'node:'.$nodes[$code];
        $this->api->as($this->p['consultant'])->patch("studies/{$study}", ['settings' => ['smed_elements' => [
            $key('CMP-SET-01') => ['type' => 'internal', 'action' => 'reduce', 'reduction_pct' => 30, 'note' => 'Standard clearance checklist; second operator clears the hopper in parallel'],
            $key('CMP-SET-02') => ['type' => 'internal', 'action' => 'externalize', 'note' => 'Change-part trolley kitted and verified before the run ends'],
            $key('CMP-SET-03') => ['type' => 'internal', 'action' => 'reduce', 'reduction_pct' => 40, 'note' => 'Pre-set turret segments off-line; quick-release punch retainers'],
            $key('CMP-SET-04') => ['type' => 'internal', 'action' => 'reduce', 'reduction_pct' => 30, 'note' => 'Start from stored recipe settings for the product'],
            $key('CMP-SET-05') => ['type' => 'internal', 'note' => 'Stays internal: first-off control is a GMP requirement'],
            $key('CMP-SET-06') => ['type' => 'internal', 'note' => 'Stays internal: QA release before the run'],
        ]]]);
        $this->toAnalysis($study);

        $f1 = $this->finding($study, 'Change parts are collected while the press is stopped', 'Collecting punches, dies and feeder parts is internal today and the most variable element; on alternate changeovers the punch set was not in the tooling store.',
            ['smed:elements[CMP-SET-02].per_changeover_s', 'smed:current.internal_s', 'smed:internal_reduction_share'], 'waste', 'high', 'high', 'confirmed', 'No kitting step before the run ends; tooling store not organised by product.');
        $r1 = $this->recommendation($f1, 'Kit change parts on a trolley before the run ends', 'Moving parts collection to external work removes it from press downtime entirely; pre-setting turret segments shortens the tooling element.', 'setup_reduction', 'low', 1);
        $this->action($r1, 'Design and build the change-part trolley', $this->p['sme'], '2026-10-31', 1, ['assigned', 'in_progress']);
        $this->action($r1, 'Re-time three changeovers after the trolley trial', $this->p['consultant'], '2026-11-20', 2, ['assigned']);
        $this->opportunity($f1, 'Press hours released by the SMED plan', 'time', ['time_saved_s' => 3300, 'occurrences_per_year' => 320]);
    }

    // ---- D2 · Automotive — Line balancing of trim stations 05–06 --------------------------

    private function automotiveLineBalance(): void
    {
        $nodes = $this->importLibrary(['auto.assembly']);
        $shifts = $this->shifts();
        $ops = $this->operators(['OP-411', 'OP-412']);
        $project = $this->project('OPX-TRIM-02', 'Trim line 1 rebalance', 'TRIM-1', 'Balance trim line 1 to the new model-mix takt.');
        $stations = ['T1-05' => 'ST05', 'T1-06' => 'ST06'];
        $assign = [];
        foreach ($nodes as $code => $id) {
            if (preg_match('/^(T1-0[56])-\d+$/', $code, $m)) {
                $assign['node:'.$id] = $stations[$m[1]];
            }
        }
        $study = $this->study($project, [
            'code' => 'LB-T1-01', 'name' => 'Trim Line 1 Balance (stations 05–06)', 'method' => 'LINE_BALANCING', 'org_unit_id' => $this->unit('TRIM-1'), 'process_node_id' => $nodes['ASM'],
            'objective' => 'Load stations 05 and 06 against the new takt and propose a balance.',
            'scope' => 'Door fitment and wiring harness tasks, model M3, day shift.',
            'settings' => [
                'rating_method' => 'study_level', 'study_rating' => 100, 'allowance_method' => 'percent', 'allowance_percent' => 12,
                'available_minutes_per_period' => 450, 'demand_per_period' => 450, 'precedence_mode' => 'sequence',
                'stations' => [['code' => 'ST05', 'name' => 'Door fitment'], ['code' => 'ST06', 'name' => 'Wiring harness']],
                'element_stations' => $assign,
            ],
            'planned_observation_count' => 96,
        ]);
        $this->start($study);

        $base = ['T1-05-01' => 18, 'T1-05-02' => 14, 'T1-05-03' => 16, 'T1-05-04' => 12, 'T1-05-05' => 9, 'T1-06-01' => 10, 'T1-06-02' => 28, 'T1-06-03' => 24];
        $items = [];
        $t = CarbonImmutable::parse('2026-09-29 07:05:00', 'Europe/Berlin');
        for ($c = 1; $c <= 12; $c++) {
            foreach ($base as $code => $sec) {
                $d = $this->vary($sec, 0.08);
                $items[] = $this->obs($nodes[$code], $t, $d, ['cycle_no' => $c, 'operator_id' => $ops[str_starts_with($code, 'T1-05') ? 0 : 1], 'shift_id' => $shifts['A']]);
                $t = $t->addSeconds($d + 1);
            }
            $t = $t->addSeconds(mt_rand(4, 10));
        }
        $this->capture($study, $items);
        $this->toAnalysis($study);

        $f1 = $this->finding($study, 'Both stations run above the new takt', 'With 450 minutes and 450 vehicles a shift, takt is 60 s; stations 05 and 06 each carry more work than that, so the line cannot reach demand with two stations.',
            ['line-balance:takt_s', 'line-balance:stations[ST05].load_s', 'line-balance:stations[ST06].load_s', 'line-balance:min_stations'], 'bottleneck', 'high', 'high', 'confirmed', 'The new model-mix demand shortened takt; station content was not re-planned.');
        $r1 = $this->recommendation($f1, 'Rebalance the door and harness tasks over three stations', 'The proposed balance keeps the task order and brings every station under takt with three stations.', 'rebalance', 'medium', 1);
        $this->action($r1, 'Validate the three-station layout with the line team', $this->p['sme'], '2026-10-24', 1, ['assigned']);
        $this->transition($study, ['review'], $this->p['pm']);
    }

    // ---- D3 · Automotive — OEE of two press lines -----------------------------------------

    private function automotivePressOee(): void
    {
        $nodes = $this->importLibrary(['auto.press.run']);
        $shifts = $this->shifts();
        $lines = [];
        foreach ([['PL-1', 'Press line 1 (servo, 4 stations)'], ['PL-2', 'Press line 2 (mechanical, 5 stations)']] as [$code, $name]) {
            $lines[$code] = $this->api->as($this->p['admin'])->post('equipment', ['organization_id' => $this->org, 'org_unit_id' => $this->unit('PRESS'), 'code' => $code, 'name' => $name])['id'];
        }
        $project = $this->project('OPX-PRS-01', 'Press shop OEE baseline', 'PRESS', 'Measure the OEE of both press lines and find the largest losses.');
        $study = $this->study($project, [
            'code' => 'OEE-PRS-01', 'name' => 'Press Line OEE Baseline', 'method' => 'OEE', 'org_unit_id' => $this->unit('PRESS'), 'process_node_id' => $nodes['PRS-RUN'],
            'objective' => 'Baseline OEE of press lines 1 and 2 over two shifts and rank the six big losses.',
            'scope' => 'Door outer and inner panels, both press lines, shifts A and B on one production day.',
            'settings' => ['ideal_rate_per_hour' => 600, 'oee_target' => 0.75],
            'planned_observation_count' => 300,
        ]);
        $this->start($study);

        $state = fn (string $c) => $this->classValue('equipment_state', $c);
        $reason = fn (string $c) => $this->classValue('delay_reason', $c);
        $items = [];
        foreach (['PL-1' => ['mechanical_failure', 18, 0.93, 0.015], 'PL-2' => ['electrical_failure', 25, 0.86, 0.028]] as $line => [$failure, $failureMin, $speed, $scrap]) {
            foreach (['A' => '06:00', 'B' => '14:00'] as $shift => $from) {
                $t = CarbonImmutable::parse("2026-10-06 {$from}:00", 'Europe/Berlin');
                $end = $t->addHours(8);
                // The shift's stops in order (die changes, breaks, a breakdown on shift A, bursts of short
                // stops); the running time between them is spread evenly so the shift is fully accounted for.
                $minorPerBlock = $line === 'PL-2' ? [3, 4] : [2, 3];
                $burst = fn () => array_map(fn () => ['minor_stop', mt_rand(120, 300), $this->pick(['jam', 'jam', 'starved', 'blocked'])], range(1, mt_rand(...$minorPerBlock)));
                $stops = [['setup', $this->vary(1500, 0.2), 'changeover'], ...$burst(), ['planned_stop', 900, null], ...$burst()];
                if ($shift === 'A') {
                    $stops[] = ['breakdown', $failureMin * 60, $failure];
                }
                $stops = [...$stops, ['planned_stop', 1800, null], ...$burst(), ['setup', $this->vary(1200, 0.2), 'changeover'], ...$burst()];
                $runEach = (8 * 3600 - array_sum(array_column($stops, 1))) / (count($stops) + 1);
                $plan = [];
                foreach ($stops as $stop) {
                    $plan[] = ['running', $this->vary($runEach, 0.15), null];
                    $plan[] = $stop;
                }
                $plan[] = ['running', PHP_INT_MAX, null];   // runs to the end of the shift
                foreach ($plan as [$st, $sec, $r]) {
                    $sec = min($sec, $end->getTimestamp() - $t->getTimestamp());
                    if ($sec <= 0) {
                        continue;
                    }
                    $items[] = $this->obs($nodes['PRS-RUN'], $t, $sec, ['equipment_id' => $lines[$line], 'shift_id' => $shifts[$shift],
                        'classifications' => array_values(array_filter([$state($st), $r ? $reason($r) : null]))]);
                    if ($st === 'running') {
                        $made = (int) floor($sec / 6 * $speed);
                        $rejects = (int) round($made * $scrap * (0.7 + mt_rand(0, 60) / 100));
                        $items[] = $this->obs($nodes['PRS-RUN'], $t->addSeconds($sec), 0, ['equipment_id' => $lines[$line], 'shift_id' => $shifts[$shift],
                            'quantity' => $made - $rejects, 'reject_quantity' => $rejects, 'unit' => 'panels']);
                    }
                    $t = $t->addSeconds($sec);
                }
            }
        }
        $this->capture($study, $items);
        $this->toAnalysis($study);

        $f1 = $this->finding($study, 'Short stops cost press line 2 more time than its breakdown', 'Jams, starved and blocked stops of two to five minutes add up to more lost press time than the electrical breakdown, and line 2 also runs further below its rated speed.',
            ['oee:oee', 'oee:losses.minor_stops_s', 'oee:losses.breakdowns_s', 'oee:stop_reasons[Jam or blockage].time_s'], 'equipment', 'high', 'medium', 'investigating', null);
        $r1 = $this->recommendation($f1, 'Autonomous maintenance on the line 2 transfer', 'Daily cleaning, inspection and fixed adjustment of the transfer fingers where most jams start; log every stop over one minute with its cause for four weeks.', 'maintenance_strategy', 'low', 1);
        $this->action($r1, 'Set up the daily transfer check sheet with the line team', $this->p['sme'], '2026-10-30', 1, ['assigned', 'in_progress']);
        $this->opportunity($f1, 'Press time recovered from short stops on line 2', 'time', ['time_saved_s' => 1200, 'occurrences_per_year' => 480]);
    }

    // ---- E · Healthcare — Patient Registration Process Study ------------------------------

    private function healthcareRegistration(): void
    {
        $project = $this->project('OPX-OPD-01', 'Outpatient access improvement', 'OPD', 'Shorten the time from arrival to being routed to a clinic.');
        $study = $this->study($project, [
            'code' => 'PS-REG-01', 'name' => 'Patient Registration Process Study', 'method' => 'PROCESS_STUDY', 'org_unit_id' => $this->unit('OPD-REG'),
            'objective' => 'Measure lead time, waiting, handoffs and rework from arrival to routing.',
            'scope' => 'Walk-in outpatients, weekday mornings, front desk and billing.',
            'settings' => ['accuracy_target' => 0.1],
            'planned_observation_count' => 150,
        ]);
        $map = $this->api->as($this->p['consultant'])->post('process-maps', ['study_id' => $study, 'name' => 'Registration — as-is']);
        $graph = $this->api->put("process-maps/{$map['id']}", [
            'lanes' => [['key' => 'patient', 'name' => 'Patient', 'kind' => 'customer'], ['key' => 'front', 'name' => 'Front desk', 'kind' => 'department'], ['key' => 'billing', 'name' => 'Billing & insurance', 'kind' => 'department']],
            'steps' => [
                ['key' => 'start', 'type' => 'start', 'name' => 'Patient arrives', 'lane' => 'patient', 'x' => 0, 'y' => 0],
                ['key' => 'token', 'type' => 'activity', 'code' => 'REG-01', 'name' => 'Issue token', 'lane' => 'front', 'x' => 160, 'y' => 120],
                ['key' => 'queue', 'type' => 'wait', 'code' => 'REG-02', 'name' => 'Wait for registration counter', 'lane' => 'patient', 'x' => 320, 'y' => 0],
                ['key' => 'details', 'type' => 'activity', 'code' => 'REG-03', 'name' => 'Capture patient details', 'lane' => 'front', 'x' => 480, 'y' => 120],
                ['key' => 'handoff', 'type' => 'handoff', 'code' => 'REG-03H', 'name' => 'Send file to billing', 'lane' => 'front', 'x' => 640, 'y' => 120],
                ['key' => 'insurance', 'type' => 'activity', 'code' => 'REG-04', 'name' => 'Verify insurance or payment', 'lane' => 'billing', 'x' => 800, 'y' => 240],
                ['key' => 'ok', 'type' => 'decision', 'code' => 'REG-04D', 'name' => 'Documents complete?', 'lane' => 'billing', 'x' => 960, 'y' => 240],
                ['key' => 'fix', 'type' => 'rework', 'code' => 'REG-04R', 'name' => 'Collect missing documents', 'lane' => 'front', 'x' => 960, 'y' => 120],
                ['key' => 'file', 'type' => 'activity', 'code' => 'REG-05', 'name' => 'Create file and route to clinic', 'lane' => 'front', 'x' => 1120, 'y' => 120],
                ['key' => 'end', 'type' => 'end', 'name' => 'Routed to clinic', 'lane' => 'patient', 'x' => 1280, 'y' => 0],
            ],
            'flows' => [
                ['from' => 'start', 'to' => 'token'], ['from' => 'token', 'to' => 'queue'], ['from' => 'queue', 'to' => 'details'], ['from' => 'details', 'to' => 'handoff'],
                ['from' => 'handoff', 'to' => 'insurance'], ['from' => 'insurance', 'to' => 'ok'], ['from' => 'ok', 'to' => 'file', 'label' => 'Yes'],
                ['from' => 'ok', 'to' => 'fix', 'label' => 'No', 'kind' => 'rework'], ['from' => 'fix', 'to' => 'insurance', 'kind' => 'rework'], ['from' => 'file', 'to' => 'end'],
            ],
        ]);
        $this->api->post("process-maps/{$map['id']}/publish");
        $step = collect($graph['steps'])->pluck('id', 'code')->all();
        $this->start($study);

        $items = [];
        $docs = $this->classValue('delay_reason', 'documents');
        foreach (['2026-09-21', '2026-09-22'] as $di => $date) {
            $arrival = CarbonImmutable::parse("{$date} 08:00:00", 'Asia/Dubai');
            for ($p = 1; $p <= 10; $p++) {
                $case = sprintf('P%d-%02d', $di + 1, $p);
                $t = $arrival->addMinutes(($p - 1) * 6 + mt_rand(0, 3));
                $path = [['REG-01', 45], ['REG-02', 120 + $p * 55], ['REG-03', 180], ['REG-03H', 40], ['REG-04', 150], ['REG-04D', 20]];
                if ($p % 4 === 0) {
                    $path = [...$path, ['REG-04R', 300], ['REG-04', 120], ['REG-04D', 15]];
                }
                $path[] = ['REG-05', 90];
                foreach ($path as [$code, $sec]) {
                    $d = $this->vary($sec, $code === 'REG-02' ? 0.25 : 0.12);
                    $extra = ['case_ref' => $case];
                    if ($code === 'REG-04R') {
                        $extra['classifications'] = [$docs];
                        $extra['notes'] = 'Insurance card copy missing.';
                    }
                    $items[] = ['client_uuid' => (string) Str::uuid(), 'process_map_step_id' => $step[$code], 'started_at' => $t->toIso8601String(),
                        'ended_at' => $t->addSeconds($d)->toIso8601String(), 'duration_ms' => $d * 1000, 'submit' => true] + $extra;
                    $t = $t->addSeconds($d + ($code === 'REG-03H' ? mt_rand(60, 180) : mt_rand(0, 15)));
                }
            }
        }
        $this->capture($study, $items);
        $this->toAnalysis($study);

        $f1 = $this->finding($study, 'Waiting is the largest part of registration lead time', 'Patients spend most of the registration lead time waiting for the counter and for the file to reach billing; every patient passes four handoffs.',
            ['process:waiting_time_s.mean', 'process:lead_time_s.mean', 'process:handoffs.mean'], 'waiting', 'high', 'high', 'confirmed', null);
        $f2 = $this->finding($study, 'One in four patients loops back for missing documents', 'Missing insurance documents send the file back to the front desk and through verification a second time.',
            ['process:rework.mean'], 'quality', 'medium', 'medium', 'investigating', null);
        $r1 = $this->recommendation($f1, 'Pre-registration by phone or web the day before', 'Capturing details and insurance before arrival removes the counter queue for booked patients.', 'eliminate', 'medium', 1);
        $this->action($r1, 'Pilot pre-registration for orthopaedics clinic', $this->p['pm'], '2026-11-01', 1, ['assigned']);
        $r2 = $this->recommendation($f2, 'Document checklist at token issue', 'Checking the insurance card and ID at token issue catches missing documents before the queue.', 'standardise', 'low', 2);
        $a2 = $this->action($r2, 'Introduce document checklist at token desk', $this->p['sme'], '2026-10-12', 2);
        $this->progressAction($a2, ['in_progress', 'completed']);
        $this->opportunity($f1, 'Patient waiting hours avoided', 'time', ['time_saved_s' => 300, 'occurrences_per_year' => 45000]);
        $this->transition($study, ['review'], $this->p['pm']);
    }

    // ---- Building blocks ------------------------------------------------------------------

    private function applyTemplate(string $code): void
    {
        $registry = app(TemplateRegistry::class);
        $version = app(TenantContext::class)->runAsPlatform(fn () => $registry->ensurePublished($code));
        $this->versionId = $version->id;
        $sections = array_values(array_diff(ApplyIndustryTemplate::SECTIONS, ['org_levels']));
        $this->api->as($this->p['admin'])->post('templates/apply', ['version_id' => $version->id, 'organization_id' => $this->org, 'sections' => $sections]);
    }

    /** @return array<string, string> code → process node id (the imported subtree and its ancestors) */
    private function importLibrary(array $keys): array
    {
        $this->api->as($this->p['admin'])->post('process-library/import', ['version_id' => $this->versionId, 'organization_id' => $this->org, 'node_keys' => $keys]);

        return app(TenantContext::class)->runAs($this->tenant, fn () => ProcessNode::query()->where('organization_id', $this->org)->pluck('id', 'code')->all());
    }

    /** @var array{A: string, B: string}|null */
    private ?array $shiftIds = null;

    /** @return array{A: string, B: string} the workspace's two shifts (created once) */
    private function shifts(): array
    {
        if ($this->shiftIds !== null) {
            return $this->shiftIds;
        }
        $a = $this->api->as($this->p['admin'])->post('shifts', ['organization_id' => $this->org, 'code' => 'A', 'name' => 'Shift A (morning)', 'start_time' => '06:00', 'end_time' => '14:00']);
        $b = $this->api->post('shifts', ['organization_id' => $this->org, 'code' => 'B', 'name' => 'Shift B (afternoon)', 'start_time' => '14:00', 'end_time' => '22:00']);

        return $this->shiftIds = ['A' => $a['id'], 'B' => $b['id']];
    }

    /** @return list<string> */
    private function operators(array $codes): array
    {
        return array_map(fn ($c) => $this->api->as($this->p['admin'])->post('operators', ['organization_id' => $this->org, 'code' => $c])['id'], $codes);
    }

    private function project(string $code, string $name, string $unit, string $objective): string
    {
        $id = $this->api->as($this->p['pm'])->post('projects', [
            'organization_id' => $this->org, 'code' => $code, 'name' => $name, 'objective' => $objective, 'primary_org_unit_id' => $this->unit($unit),
            'manager_id' => $this->p['pm']->id, 'starts_on' => '2026-09-01', 'ends_on' => '2026-12-31',
        ])['id'];
        $this->api->post("projects/{$id}/transition", ['status' => 'active']);

        return $id;
    }

    private function study(string $project, array $data, ?User $observer = null): string
    {
        $id = $this->api->as($this->p['pm'])->post('studies', $data + ['project_id' => $project, 'starts_on' => '2026-09-14', 'ends_on' => '2026-10-15', 'members' => [
            ['user_id' => $this->p['pm']->id, 'role' => 'project_manager'],
            ['user_id' => $this->p['consultant']->id, 'role' => 'lead'],
            ['user_id' => ($observer ?? $this->p['observer'])->id, 'role' => 'observer'],
            ['user_id' => $this->p['sme']->id, 'role' => 'sme'],
            ['user_id' => $this->p['viewer']->id, 'role' => 'customer_representative'],
        ]])['id'];
        $this->api->post("studies/{$id}/transition", ['status' => 'planned']);

        return $id;
    }

    private function start(string $study): void
    {
        $this->transition($study, ['scheduled', 'in_progress'], $this->p['pm']);
    }

    private function toAnalysis(string $study): void
    {
        $this->transition($study, ['data_collection_complete', 'analysis'], $this->p['consultant']);
    }

    private function transition(string $study, array $statuses, User $as): void
    {
        foreach ($statuses as $s) {
            $this->api->as($as)->post("studies/{$study}/transition", ['status' => $s]);
        }
    }

    private function capture(string $study, array $items, ?User $observer = null): void
    {
        foreach (array_chunk($items, 200) as $chunk) {
            $res = $this->api->as($observer ?? $this->p['observer'])->post("studies/{$study}/observations/batch", ['items' => $chunk]);
            $bad = array_filter($res, fn ($r) => ! in_array($r['status'], ['created', 'existing'], true));
            if ($bad) {
                throw new \RuntimeException('Demo capture failed: '.json_encode(array_slice(array_values($bad), 0, 3)));
            }
        }
    }

    private function obs(string $node, CarbonImmutable $at, int $seconds, array $extra = []): array
    {
        return array_filter([
            'client_uuid' => (string) Str::uuid(), 'process_node_id' => $node, 'started_at' => $at->toIso8601String(),
            'ended_at' => $seconds > 0 ? $at->addSeconds($seconds)->toIso8601String() : null, 'duration_ms' => $seconds * 1000, 'submit' => true,
        ] + $extra, fn ($v) => $v !== null);
    }

    private function finding(string $study, string $title, string $description, array $metrics, string $category, string $severity, string $confidence, string $rootStatus, ?string $rootCause, bool $approve = true): string
    {
        $id = $this->api->as($this->p['consultant'])->post('findings', [
            'study_id' => $study, 'title' => $title, 'description' => $description, 'root_cause' => $rootCause,
            'category_value_id' => $this->classValue('finding_category', $category)['value_id'], 'severity_value_id' => $this->classValue('severity', $severity)['value_id'],
            'confidence' => $confidence, 'root_cause_status' => $rootStatus,
            'evidence' => array_map(fn ($k) => ['type' => 'metric', 'metric_key' => $k], $metrics),
        ])['id'];
        if ($approve) {
            $this->api->post("findings/{$id}/submit");
            $this->api->as($this->p['pm'])->post("findings/{$id}/review", ['decision' => 'approve']);
        }

        return $id;
    }

    private function recommendation(string $finding, string $title, string $rationale, string $category, string $risk, int $priority): string
    {
        $id = $this->api->as($this->p['consultant'])->post("findings/{$finding}/recommendations", [
            'title' => $title, 'rationale' => $rationale, 'risk' => $risk, 'priority' => $priority, 'effort' => $risk === 'low' ? 'S' : 'M',
            'category_value_id' => $this->classValue('recommendation_category', $category)['value_id'],
        ])['id'];
        $this->api->as($this->p['pm'])->post("recommendations/{$id}/approve", ['decision' => 'approve']);

        return $id;
    }

    private function action(string $rec, string $title, User $owner, string $due, int $priority, array $moves = []): string
    {
        $id = $this->api->as($this->p['pm'])->post("recommendations/{$rec}/actions", ['title' => $title, 'owner_id' => $owner->id, 'due_on' => $due, 'priority' => $priority])['id'];
        $this->owners[$id] = $owner;
        $this->progressAction($id, $moves);

        return $id;
    }

    private function progressAction(string $id, array $moves, bool $validate = false, ?string $note = null): void
    {
        foreach ($moves as $m) {
            $this->api->as($this->p['pm'])->post("actions/{$id}/transition", ['status' => $m] + ($m === 'blocked' ? ['note' => $note ?? 'Blocked'] : ($m === 'completed' ? ['note' => 'Done and checked on the floor.'] : [])));
            $this->api->as($this->owners[$id] ?? $this->p['pm'])->post("actions/{$id}/comments", ['body' => match ($m) {
                'in_progress' => 'Started.', 'completed' => 'Finished — please validate.', 'blocked' => $note ?? 'Blocked.', default => 'Updated.',
            }]);
        }
        if ($validate) {
            $this->api->as($this->p['pm'])->post("actions/{$id}/verify", ['validation_note' => 'Validated on the floor with a follow-up observation.']);
        }
    }

    private function opportunity(string $finding, string $title, string $method, array $inputs, ?string $currency = null): void
    {
        $this->api->as($this->p['consultant'])->post("findings/{$finding}/opportunities", array_filter(['title' => $title, 'method' => $method, 'inputs' => $inputs, 'currency' => $currency]));
    }

    private function unit(string $code): string
    {
        return app(TenantContext::class)->runAs($this->tenant, fn () => OrgUnit::query()->where('organization_id', $this->org)->where('code', $code)->value('id'))
            ?? throw new \RuntimeException("Demo seed: unknown org unit {$code}");
    }

    /** @return array{scheme_id: string, value_id: string} */
    private function classValue(string $scheme, string $code): array
    {
        return app(TenantContext::class)->runAs($this->tenant, function () use ($scheme, $code) {
            $s = ClassificationScheme::query()->where('code', $scheme)->whereHas('values', fn ($q) => $q->where('code', $code))
                ->orderByRaw("CASE WHEN template_key = 'generic' THEN 1 ELSE 0 END")->first()
                ?? throw new \RuntimeException("Demo seed: no value {$scheme}.{$code}");

            return ['scheme_id' => $s->id, 'value_id' => ClassificationValue::query()->where('scheme_id', $s->id)->where('code', $code)->value('id')];
        });
    }

    private function vary(int|float $seconds, float $pct): int
    {
        return max(1, (int) round($seconds * (1 + (mt_rand(-1000, 1000) / 1000) * $pct)));
    }

    private function pick(array $values): mixed
    {
        return $values[mt_rand(0, count($values) - 1)];
    }

    private function weighted(array $weights): string
    {
        $r = mt_rand(1, array_sum($weights));
        foreach ($weights as $k => $w) {
            if (($r -= $w) <= 0) {
                return $k;
            }
        }

        return array_key_first($weights);
    }
}
