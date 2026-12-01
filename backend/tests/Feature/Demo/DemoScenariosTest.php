<?php

namespace Tests\Feature\Demo;

use App\Modules\Tenancy\Models\Tenant;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The five Phase 1 demo scenarios seed end to end through the public API, and each lands in
 * the state the demo script expects.
 */
class DemoScenariosTest extends TestCase
{
    public function test_demo_scenarios_a_to_e(): void
    {
        Storage::fake('local');
        $this->seed(DemoSeeder::class);

        $rows = Tenant::query()->where('is_demo', true)->get()->mapWithKeys(fn (Tenant $t) => [$t->slug => $this->inTenant($t, fn () => DB::selectOne("select s.code, s.method, s.status,
                (select count(*) from observations o where o.study_id = s.id and o.status = 'submitted') obs,
                (select count(*) from findings f where f.study_id = s.id and f.status = 'approved') approved,
                (select count(*) from opportunities op join findings f on f.id = op.finding_id where f.study_id = s.id) opps,
                (select count(*) from ai_interactions where status <> 'succeeded') ai_failed,
                (select count(*) from report_runs where status = 'done') reports
            from studies s order by s.created_at, s.id limit 1"))]);

        $expect = [
            'demo-chemical' => ['TS-FLT-01', 'time', 'review', 84],
            'demo-pharma' => ['WS-CMP-01', 'work_sampling', 'review', null],
            'demo-paper' => ['TS-RC-01', 'time_motion', 'completed', 70],
            'demo-auto' => ['TS-T105-01', 'time_motion', 'review', 75],
            'demo-health' => ['PS-REG-01', 'process', 'review', null],
        ];
        foreach ($expect as $slug => [$code, $method, $status, $obs]) {
            $r = $rows[$slug] ?? null;
            $this->assertNotNull($r, "{$slug} has no study");
            $this->assertSame([$code, $method, $status], [$r->code, $r->method, $r->status], $slug);
            if ($obs !== null) {
                $this->assertSame($obs, (int) $r->obs, $slug);
            }
            $this->assertGreaterThan(0, (int) $r->approved, "{$slug} has an approved finding");
            $this->assertGreaterThan(0, (int) $r->opps, "{$slug} has an estimated opportunity");
        }
        $this->assertGreaterThan(150, (int) $rows['demo-pharma']->obs);
        $this->assertGreaterThan(140, (int) $rows['demo-health']->obs);

        $this->assertSame(0, (int) $rows->sum('ai_failed'), 'every demo AI call succeeds');
        $this->assertSame(1, (int) $rows['demo-paper']->reports, 'the completed study has its report');
        foreach (Tenant::query()->where('is_demo', true)->get() as $t) {
            $this->assertSame(0, $this->inTenant($t, fn () => DB::table('personal_access_tokens')->where('name', 'demo-seed')->count()), 'seeding tokens are revoked');
        }
        $this->assertTrue(Tenant::query()->where('slug', 'demo-health')->value('is_demo'));

        // §77: Study A (Batch 101, Observer 1), B (Batch 102, Observer 2), C (QA, Observer 3) at the same time.
        $chem = Tenant::query()->where('slug', 'demo-chemical')->first();
        $concurrent = $this->inTenant($chem, fn () => DB::select("select s.code, s.status, u.email,
                (select string_agg(distinct b.batch_no, ',' order by b.batch_no) from study_batches sb join batches b on b.id = sb.batch_id where sb.study_id = s.id) batches,
                (select count(*) from observations o where o.study_id = s.id) obs,
                (select count(distinct o.observer_id) from observations o where o.study_id = s.id) observers,
                (select min(o.started_at) from observations o where o.study_id = s.id) first_at,
                (select max(o.ended_at) from observations o where o.study_id = s.id) last_at
            from studies s join study_members m on m.study_id = s.id and m.role = 'observer' join users u on u.id = m.user_id
            where s.code like 'FCS-%' order by s.code"));
        $this->assertSame(['FCS-A', 'FCS-B', 'FCS-C'], array_column($concurrent, 'code'));
        $this->assertSame(['in_progress'], array_values(array_unique(array_column($concurrent, 'status'))), 'all three running');
        $this->assertSame(['observer@demo-chemical.demo', 'observer2@demo-chemical.demo', 'observer3@demo-chemical.demo'], array_column($concurrent, 'email'));
        $this->assertSame(['B-101', 'B-102', 'B-101,B-102'], array_column($concurrent, 'batches'));
        foreach ($concurrent as $c) {
            $this->assertGreaterThan(0, (int) $c->obs, $c->code);
            $this->assertSame(1, (int) $c->observers, "{$c->code}: captured only by its own observer");
        }
        // The three capture windows overlap: they really ran at the same time.
        $this->assertLessThan(min(array_map(fn ($c) => strtotime($c->last_at), $concurrent)), max(array_map(fn ($c) => strtotime($c->first_at), $concurrent)));

        // Labels resolve inside each workspace even though one process seeded all five.
        $paper = Tenant::query()->where('slug', 'demo-paper')->first();
        $labels = $this->inTenant($paper, function () {
            $study = \App\Modules\Engagement\Models\Study::query()->firstOrFail();
            $cmp = app(\App\Modules\Analysis\Services\AnalysisCache::class)->get($study, 'comparison', [], ['dimension' => 'operator'])['data'];

            return collect($cmp['elements'][0]['groups'])->pluck('label')->sort()->values()->all();
        });
        $this->assertSame(['OP-301', 'OP-302'], $labels);

        // Phase 2 methodologies: an SMED study (pharma) and a line balance (automotive) with real figures.
        $pharma = Tenant::query()->where('slug', 'demo-pharma')->first();
        $smed = $this->inTenant($pharma, function () {
            $study = \App\Modules\Engagement\Models\Study::query()->where('code', 'SMED-CMP-01')->firstOrFail();

            return ['status' => $study->status, 'a' => app(\App\Modules\Analysis\Services\AnalysisCache::class)->get($study, 'smed')['data'], 'findings' => DB::table('findings')->where('study_id', $study->id)->where('status', 'approved')->count()];
        });
        $this->assertSame('analysis', $smed['status']);
        $this->assertSame(6, $smed['a']['changeovers']);
        $this->assertSame([], $smed['a']['unclassified'], 'every element classified in the SMED workshop');
        $this->assertGreaterThan(0.3, $smed['a']['internal_reduction_share']);
        $this->assertNotNull($smed['a']['annual']['hours_freed_per_year']);
        $this->assertSame(1, $smed['findings']);

        $auto = Tenant::query()->where('slug', 'demo-auto')->first();
        $line = $this->inTenant($auto, function () {
            $study = \App\Modules\Engagement\Models\Study::query()->where('code', 'LB-T1-01')->firstOrFail();

            return ['status' => $study->status, 'a' => app(\App\Modules\Analysis\Services\AnalysisCache::class)->get($study, 'line-balance')['data']];
        });
        $this->assertSame('review', $line['status']);
        $this->assertEqualsWithDelta(60, $line['a']['takt_s'], 0.01);
        $this->assertSame(3, $line['a']['proposal']['metrics']['stations'], 'keeping the task order, three stations reach takt');
        $this->assertSame(['ST05', 'ST06'], array_column($line['a']['stations'], 'code'));
        $this->assertFalse($line['a']['current']['meets_takt']);
        $this->assertSame(3, $line['a']['min_stations']);
        $this->assertTrue($line['a']['proposal']['metrics']['meets_takt']);
        $this->assertSame([], $line['a']['unassigned']);

        $oee = $this->inTenant($auto, function () {
            $study = \App\Modules\Engagement\Models\Study::query()->where('code', 'OEE-PRS-01')->firstOrFail();

            return ['status' => $study->status, 'a' => app(\App\Modules\Analysis\Services\AnalysisCache::class)->get($study, 'oee')['data']];
        });
        $a = $oee['a'];
        $this->assertSame('analysis', $oee['status']);
        $this->assertEqualsWithDelta(4 * 8 * 3600, $a['observed_s'], 1, 'two lines × two 8-hour shifts');
        $this->assertSame(['PL-1 Press line 1 (servo, 4 stations)', 'PL-2 Press line 2 (mechanical, 5 stations)'], array_column($a['by_equipment'], 'label'));
        $this->assertGreaterThan($a['by_equipment'][1]['oee'], $a['by_equipment'][0]['oee'], 'line 2 is the weaker line');
        $this->assertGreaterThan($a['losses']['breakdowns_s'], $a['losses']['minor_stops_s'], 'the finding: short stops outweigh breakdowns');
        $this->assertSame(2, $a['reliability']['breakdowns']);
        $this->assertGreaterThan(0.5, $a['oee']);
        $this->assertLessThan(0.75, $a['oee']);
        $this->assertSame([], $a['notes']);
    }
}
