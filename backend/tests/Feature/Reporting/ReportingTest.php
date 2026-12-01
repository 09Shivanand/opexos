<?php

namespace Tests\Feature\Reporting;

use App\Modules\Engagement\Models\Study;
use App\Modules\Files\Models\StoredFile;
use App\Modules\Identity\Models\User;
use App\Modules\Process\Models\ProcessNode;
use App\Modules\Reporting\Models\ReportRun;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use OpenSpout\Reader\XLSX\Reader;
use Tests\Concerns\BuildsStudies;
use Tests\TestCase;

class ReportingTest extends TestCase
{
    use BuildsStudies;

    private Tenant $tenant;

    private User $admin;

    private User $consultant;

    private Study $study;

    /** @var array<string, ProcessNode> */
    private array $nodes;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        [$this->tenant, $this->admin] = $this->makeTenant('paper');
        $s = $this->industryStudy($this->tenant, $this->admin, 'pulp_paper', 'pp.pm.reel_change', 'time_motion', ['rating_enabled' => true, 'allowance_percent' => 10]);
        [$this->study, $this->nodes] = [$s['study'], $s['nodes']];
        $this->consultant = $this->makeUser($this->tenant, 'consultant');
        $this->addStudyMember($this->tenant, $this->study, $this->consultant, 'lead');
        $wait = $this->classValue($this->tenant, 'motion', 'wait');
        $crane = $this->classValue($this->tenant, 'delay_reason', 'crane');

        $t = CarbonImmutable::parse('2026-09-05 06:00:00', 'UTC');
        $first = null;
        for ($c = 1; $c <= 6; $c++) {
            foreach (['RC-01' => 60, 'RC-02' => 90, 'RC-03' => 120, 'RC-05' => 100] as $code => $sec) {
                $extra = ['performance_rating' => 105] + ($code === 'RC-02' && $c <= 3 ? ['classifications' => [$wait, $crane]] : []);
                $o = $this->observe($this->tenant, $this->study, $this->consultant, $this->nodes[$code], $sec + $c, $t, $extra);
                $first ??= $o->id;
                $t = $t->addSeconds($sec + $c);
            }
        }

        // One approved finding with a recommendation and an action; one draft that must never print.
        $this->actingAsUser($this->consultant);
        $approved = $this->postJson('/api/v1/findings', ['study_id' => $this->study->id, 'title' => 'Crane availability delays empty spool positioning', 'description' => 'In half of the cycles the crane was busy at the winder.'])->json('data.id');
        $this->postJson("/api/v1/findings/{$approved}/evidence", ['type' => 'metric', 'metric_key' => 'delays:reasons[crane].time_s'])->assertCreated();
        $this->postJson("/api/v1/findings/{$approved}/submit")->assertOk();
        $this->postJson('/api/v1/findings', ['study_id' => $this->study->id, 'title' => 'DRAFT-ONLY speculation', 'description' => 'Not reviewed.'])->assertCreated();
        $this->actingAsUser($this->admin)->postJson("/api/v1/findings/{$approved}/review", ['decision' => 'approve'])->assertOk();
        $rec = $this->actingAsUser($this->consultant)->postJson("/api/v1/findings/{$approved}/recommendations", ['title' => 'Dedicated crane window for reel change', 'rationale' => 'Reserve the crane two minutes before turn-up.'])->json('data.id');
        $this->actingAsUser($this->admin)->postJson("/api/v1/recommendations/{$rec}/approve", ['decision' => 'approve'])->assertOk();
        $this->postJson("/api/v1/recommendations/{$rec}/actions", ['title' => 'Agree crane priority rule with winder crew', 'owner_name' => 'Shift lead PM1', 'due_on' => '2026-11-01'])->assertCreated();

        // Executive summary written and approved.
        $this->actingAsUser($this->consultant)->putJson("/api/v1/studies/{$this->study->id}/narratives/executive_summary", ['content' => 'Reel change takes about seven minutes. Crane availability is the largest avoidable delay.'])->assertOk();
        $id = $this->getJson("/api/v1/studies/{$this->study->id}/narratives")->json('data.0.id');
        $this->actingAsUser($this->admin)->postJson("/api/v1/report-narratives/{$id}/approve")->assertOk();
        $this->actingAsUser($this->admin);
    }

    private function generate(string $template, string $format): ReportRun
    {
        $runId = $this->postJson("/api/v1/studies/{$this->study->id}/reports", ['template' => $template, 'format' => $format])->assertStatus(202)->json('data.id');
        $run = $this->inTenant($this->tenant, fn () => ReportRun::query()->findOrFail($runId));
        $this->assertSame('done', $run->status, (string) $run->error);

        return $run;
    }

    private function bytes(ReportRun $run): string
    {
        return $this->inTenant($this->tenant, fn () => Storage::disk('local')->get(StoredFile::query()->findOrFail($run->file_id)->path));
    }

    public function test_pdf_study_report_contains_approved_content_only(): void
    {
        if (! is_executable('/usr/bin/pdftotext')) {
            $this->markTestSkipped('pdftotext (poppler-utils) is needed to read the PDF.');
        }
        $run = $this->generate('study_report', 'pdf');
        $pdf = $this->bytes($run);
        $this->assertStringStartsWith('%PDF-', $pdf);
        $path = tempnam(sys_get_temp_dir(), 'pdf');
        file_put_contents($path, $pdf);
        if ($dump = getenv("REPORT_DUMP")) { file_put_contents($dump, $pdf); }
        $text = preg_replace('/\s+/', ' ', (string) shell_exec('pdftotext '.escapeshellarg($path).' -'));
        @unlink($path);

        $this->assertStringContainsString('Reel change study', $text);
        $this->assertStringContainsString('Executive summary', $text);
        $this->assertStringContainsString('Crane availability is the largest avoidable delay', $text);
        $this->assertStringContainsString('Standard time', $text);
        $this->assertStringContainsString('Crane availability delays empty spool positioning', $text);
        $this->assertStringContainsString('Dedicated crane window for reel change', $text);
        $this->assertMatchesRegularExpression('/Shift lead\s(\S+\s){0,8}?PM1/', $text);
        $this->assertStringNotContainsString('DRAFT-ONLY', $text, 'unapproved findings never appear');
        $this->assertStringContainsString('Prepared with OpExOS', $text);
        $this->assertMatchesRegularExpression('/Page 1 of \d+/', $text);
        $this->assertNotNull($run->data_snapshot_hash);
    }

    public function test_branding_and_white_label(): void
    {
        $this->patchJson('/api/v1/workspace/branding', ['primary_color' => '#FFEE00'])->assertStatus(422)->assertJsonValidationErrors(['primary_color'], 'error.details');
        $this->patchJson('/api/v1/workspace/branding', ['white_label' => true])->assertStatus(409)->assertJsonPath('error.code', 'white_label_not_allowed');
        $this->inTenant($this->tenant, fn () => $this->tenant->forceFill(['settings' => ['entitlements' => ['white_label' => true]]])->save());
        $this->patchJson('/api/v1/workspace/branding', ['company_name' => 'Northwind Consulting', 'primary_color' => '#0B5345', 'white_label' => true, 'confidentiality_label' => 'Strictly confidential', 'footer_text' => 'Northwind · Mill PM1'])
            ->assertOk()->assertJsonPath('data.white_label', true)->assertJsonPath('data.company_name', 'Northwind Consulting');
        $png = UploadedFile::fake()->image('logo.png', 120, 40);
        $this->post('/api/v1/workspace/branding/logo', ['file' => $png])->assertOk()->assertJsonPath('data.has_logo', true);
        $this->assertStringStartsWith('data:image/png;base64,', $this->getJson('/api/v1/workspace/branding/logo')->json('data.url'), 'served inline: works under img-src self/data');

        $run = $this->generate('executive_summary', 'pdf');
        $path = tempnam(sys_get_temp_dir(), 'pdf');
        file_put_contents($path, $this->bytes($run));
        $text = (string) shell_exec('pdftotext '.escapeshellarg($path).' -');
        @unlink($path);
        $this->assertStringContainsString('Northwind Consulting', $text);
        $this->assertStringContainsString('Strictly confidential', $text);
        $this->assertStringNotContainsString('OpExOS', $text, 'white-label hides attribution');

        $viewer = $this->makeUser($this->tenant, 'customer_viewer');
        $this->actingAsUser($viewer)->patchJson('/api/v1/workspace/branding', ['company_name' => 'X'])->assertForbidden();
    }

    public function test_xlsx_has_one_sheet_per_section_with_real_numbers(): void
    {
        $run = $this->generate('time_study_report', 'xlsx');
        $path = tempnam(sys_get_temp_dir(), 'x').'.xlsx';
        file_put_contents($path, $this->bytes($run));
        $reader = new Reader;
        $reader->open($path);
        $sheets = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            $rows = [];
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }
            $sheets[$sheet->getName()] = $rows;
        }
        $reader->close();
        @unlink($path);

        $this->assertSame(['Reel change study', 'Scope and methodology', 'Sample summary', 'Time statistics', 'Standard time', 'Appendix'], array_keys($sheets));
        $std = $sheets['Standard time'];
        $header = array_search('Standard (s)', $std[array_key_first(array_filter($std, fn ($r) => in_array('Standard (s)', $r, true)))], true);
        $rc1 = current(array_filter($std, fn ($r) => is_string($r[0] ?? null) && str_starts_with($r[0], 'RC-01')));
        $this->assertIsFloat($rc1[$header], 'durations are numbers, not text');
        // RC-01 observed mean 63.5 s × 1.05 rating × 1.10 allowance.
        $this->assertEqualsWithDelta(63.5 * 1.05 * 1.10, $rc1[$header], 0.01);
    }

    public function test_csv_contains_raw_observations_with_classifications_and_corrections(): void
    {
        $obs = $this->inTenant($this->tenant, fn () => \App\Modules\Observation\Models\Observation::query()->where('study_id', $this->study->id)->orderBy('started_at')->first());
        $this->actingAsUser($this->consultant)->postJson("/api/v1/observations/{$obs->id}/correct", ['reason' => '=HYPERLINK("x")', 'duration_ms' => 59_000])->assertCreated();
        $this->actingAsUser($this->admin);
        $csv = $this->bytes($this->generate('observation_report', 'csv'));
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $lines = array_map('str_getcsv', array_filter(explode("\n", substr($csv, 3))));
        $this->assertSame(\App\Modules\Reporting\Renderers\CsvRenderer::COLUMNS, $lines[0]);
        $this->assertCount(1 + 24 + 1, $lines, 'every observation plus the superseded original');
        $statuses = array_count_values(array_column(array_slice($lines, 1), 2));
        $this->assertEqualsCanonicalizing(['submitted' => 24, 'superseded' => 1], $statuses);
        $col = array_search('classifications', $lines[0], true);
        $classified = array_filter(array_slice($lines, 1), fn ($l) => str_contains($l[$col], 'Wait'));
        $this->assertCount(3, $classified);
        $this->assertContains("'=HYPERLINK(\"x\")", array_column($lines, 4), 'formula injection is neutralised');
    }

    public function test_downloads_are_signed_audited_and_tenant_bound(): void
    {
        $run = $this->generate('kpi_report', 'pdf');
        $res = $this->getJson("/api/v1/report-runs/{$run->id}/download")->assertOk();
        $url = $res->json('data.url');
        $this->assertStringContainsString('signature=', $url);
        $this->get($url)->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertTrue($this->inTenant($this->tenant, fn () => \App\Modules\Audit\Models\AuditLog::query()->where('event', 'report.downloaded')->exists()));

        $this->travel(11)->minutes();
        $this->get($url)->assertForbidden();
        $this->travelBack();

        [, $rival] = $this->makeTenant('rival');
        $this->actingAsUser($rival)->getJson("/api/v1/report-runs/{$run->id}/download")->assertNotFound();
        $this->actingAsUser($rival)->getJson("/api/v1/studies/{$this->study->id}/reports")->assertNotFound();
    }

    public function test_customer_viewer_sees_reports_only_after_review_and_cannot_generate(): void
    {
        $this->generate('findings_report', 'pdf');
        $failed = $this->inTenant($this->tenant, fn () => ReportRun::create(['report_template_id' => ReportRun::query()->value('report_template_id'), 'scope_type' => 'study', 'scope_id' => $this->study->id, 'organization_id' => $this->study->organization_id, 'format' => 'pdf', 'status' => 'failed', 'error' => 'x']));
        $viewer = $this->makeUser($this->tenant, 'customer_viewer', $this->study->organization_id);
        $this->actingAsUser($viewer)->getJson("/api/v1/studies/{$this->study->id}/reports")->assertForbidden();
        $this->inTenant($this->tenant, fn () => $this->study->forceFill(['status' => 'review'])->save());
        $list = $this->actingAsUser($viewer)->getJson("/api/v1/studies/{$this->study->id}/reports")->assertOk();
        $this->assertCount(1, $list->json('data'), 'viewers see finished reports only');
        $this->assertFalse($list->json('meta.can_generate'));
        $this->getJson("/api/v1/report-runs/{$failed->id}")->assertNotFound();
        $this->postJson("/api/v1/studies/{$this->study->id}/reports", ['template' => 'study_report', 'format' => 'pdf'])->assertForbidden();
        $this->getJson("/api/v1/report-runs/{$list->json('data.0.id')}/download")->assertOk();

        // Another customer's viewer sees nothing of this study.
        $other = $this->inTenant($this->tenant, fn () => \App\Modules\Organization\Models\Organization::factory()->create());
        $outsider = $this->makeUser($this->tenant, 'customer_viewer', $other->id);
        $this->actingAsUser($outsider)->getJson("/api/v1/studies/{$this->study->id}/reports")->assertForbidden();
        $this->actingAsUser($outsider)->getJson('/api/v1/findings')->assertJsonCount(0, 'data');
    }

    public function test_project_report_and_template_rules(): void
    {
        $runId = $this->postJson("/api/v1/projects/{$this->study->project_id}/reports", ['template' => 'project_report', 'format' => 'xlsx'])->assertStatus(202)->json('data.id');
        $this->assertSame('done', $this->getJson("/api/v1/report-runs/{$runId}")->json('data.status'));
        $this->postJson("/api/v1/projects/{$this->study->project_id}/reports", ['template' => 'study_report', 'format' => 'pdf'])->assertStatus(409)->assertJsonPath('error.code', 'template_scope_mismatch');

        $tpl = collect($this->getJson('/api/v1/report-templates?scope=project')->json('data'))->firstWhere('code', 'action_plan');
        $this->patchJson("/api/v1/report-templates/{$tpl['id']}", ['sections' => [['type' => 'cover'], ['type' => 'time_statistics']]])->assertStatus(409)->assertJsonPath('error.code', 'study_only_section');
        $this->patchJson("/api/v1/report-templates/{$tpl['id']}", ['sections' => [['type' => 'cover'], ['type' => 'action_plan']]])->assertOk()->assertJsonPath('data.is_customised', true);
    }
}
