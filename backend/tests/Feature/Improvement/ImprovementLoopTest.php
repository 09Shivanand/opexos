<?php

namespace Tests\Feature\Improvement;

use App\Modules\Engagement\Models\Study;
use App\Modules\Identity\Models\User;
use App\Modules\Improvement\Models\Action;
use App\Modules\Organization\Models\Organization;
use App\Modules\Process\Models\ProcessNode;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsStudies;
use Tests\TestCase;

/** Finding (with evidence) → review → recommendation → approval → action → done → verified → benefit. */
class ImprovementLoopTest extends TestCase
{
    use BuildsStudies;

    private Tenant $tenant;

    private User $admin;

    private User $consultant;

    private User $manager;

    private Study $study;

    private Organization $org;

    /** @var array<string, ProcessNode> */
    private array $nodes;

    private string $obsId;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        [$this->tenant, $this->admin] = $this->makeTenant('loop');
        $s = $this->industryStudy($this->tenant, $this->admin, 'chemical', 'chem.filtration.change', 'time');
        [$this->study, $this->nodes, $this->org] = [$s['study'], $s['nodes'], $s['org']];
        $this->consultant = $this->makeUser($this->tenant, 'consultant');
        $this->manager = $this->makeUser($this->tenant, 'project_manager');
        $this->addStudyMember($this->tenant, $this->study, $this->consultant, 'lead');

        $t = CarbonImmutable::parse('2026-09-03 07:00:00', 'UTC');
        $elements = array_values(array_filter($this->nodes, fn ($n) => $n->id !== $this->study->process_node_id));
        for ($c = 1; $c <= 5; $c++) {
            foreach ($elements as $i => $node) {
                $o = $this->observe($this->tenant, $this->study, $this->consultant, $node, 30 + 5 * $i + $c, $t);
                $this->obsId ??= $o->id;
                $t = $t->addMinutes(2);
            }
        }
    }

    private function finding(User $as, array $extra = []): string
    {
        return $this->actingAsUser($as)->postJson('/api/v1/findings', [
            'study_id' => $this->study->id,
            'title' => 'Filter element search adds delay',
            'description' => 'Operators search for spare filter elements before every change.',
            ...$extra,
        ])->assertCreated()->json('data.id');
    }

    public function test_full_loop_with_segregation_of_duties(): void
    {
        $severity = $this->classValue($this->tenant, 'severity', 'high')['value_id'];
        $id = $this->finding($this->consultant, ['severity_value_id' => $severity]);

        // No evidence, no review.
        $this->postJson("/api/v1/findings/{$id}/submit")->assertStatus(409)->assertJsonPath('error.code', 'evidence_required');

        $first = array_values(array_filter($this->nodes, fn ($n) => $n->id !== $this->study->process_node_id))[0];
        $metric = $this->postJson("/api/v1/findings/{$id}/evidence", ['type' => 'metric', 'metric_key' => "time:elements[{$first->code}].stats.mean_s"])->assertCreated();
        $this->assertEqualsWithDelta(33.0, $metric->json('data.snapshot.value'), 1e-9, 'mean of 31..35 s, read on the server');
        $this->assertSame(5, $metric->json('data.snapshot.observation_count') / count(array_filter($this->nodes, fn ($n) => $n->id !== $this->study->process_node_id)));
        $this->postJson("/api/v1/findings/{$id}/evidence", ['type' => 'observation', 'reference_id' => $this->obsId, 'note' => 'Longest search'])
            ->assertCreated()->assertJsonPath('data.snapshot.duration_s', 31);
        $this->postJson("/api/v1/findings/{$id}/evidence", ['type' => 'metric', 'metric_key' => 'time:elements[NOPE].stats.mean_s'])->assertStatus(409)->assertJsonPath('error.code', 'invalid_metric_key');

        $this->postJson("/api/v1/findings/{$id}/submit")->assertOk()->assertJsonPath('data.status', 'in_review');
        $this->patchJson("/api/v1/findings/{$id}", ['title' => 'Changed'])->assertForbidden();

        // The evidence snapshot stays frozen even when the data later changes.
        $this->postJson("/api/v1/observations/{$this->obsId}/correct", ['reason' => 'Lap error', 'duration_ms' => 90_000])->assertCreated();
        $this->actingAsUser($this->manager)->getJson("/api/v1/findings/{$id}")->assertOk()
            ->assertJsonPath('data.evidence.0.snapshot.value', 33)->assertJsonPath('data.evidence.1.snapshot.duration_s', 31);

        // Author cannot approve (consultant has no approve right anyway; the PM is the author here).
        $pmFinding = $this->finding($this->manager);
        $this->postJson("/api/v1/findings/{$pmFinding}/evidence", ['type' => 'observation', 'reference_id' => $this->obsId])->assertCreated();
        $this->postJson("/api/v1/findings/{$pmFinding}/submit")->assertOk();
        $this->postJson("/api/v1/findings/{$pmFinding}/review", ['decision' => 'approve'])->assertStatus(409)->assertJsonPath('error.code', 'author_cannot_approve');

        $this->actingAsUser($this->manager)->postJson("/api/v1/findings/{$id}/review", ['decision' => 'reject'])->assertStatus(422);
        $this->postJson("/api/v1/findings/{$id}/review", ['decision' => 'approve'])->assertOk()->assertJsonPath('data.status', 'approved');

        // Recommendation: human-written starts accepted; its author cannot approve it.
        $rec = $this->actingAsUser($this->consultant)->postJson("/api/v1/findings/{$id}/recommendations", [
            'title' => 'Point-of-use kit for filter elements', 'rationale' => 'Removes the search before every change.', 'effort' => 'S', 'priority' => 1,
            'impact_value' => 120000, 'impact_currency' => 'INR', 'impact_unit' => 'per year',
        ])->assertCreated()->assertJsonPath('data.status', 'accepted')->json('data.id');
        $this->postJson("/api/v1/recommendations/{$rec}/actions", ['title' => 'x', 'owner_id' => $this->consultant->id])->assertStatus(409)->assertJsonPath('error.code', 'recommendation_not_approved');
        $this->actingAsUser($this->manager)->postJson("/api/v1/recommendations/{$rec}/approve", ['decision' => 'approve'])->assertOk()->assertJsonPath('data.status', 'approved');

        // Action with an owner and a due date; the customer owner moves it themselves.
        $owner = $this->makeUser($this->tenant, 'customer_viewer');
        $action = $this->postJson("/api/v1/recommendations/{$rec}/actions", ['title' => 'Build shadow board at filter station', 'owner_id' => $owner->id, 'due_on' => today()->subDays(3)->toDateString()])
            ->assertCreated()->assertJsonPath('data.overdue', true)->assertJsonPath('data.days_overdue', 3)->json('data.id');
        $this->postJson("/api/v1/recommendations/{$rec}/actions", ['title' => 'No owner'])->assertStatus(409)->assertJsonPath('error.code', 'owner_required');
        $this->assertTrue($this->inTenant($this->tenant, fn () => \App\Modules\Notifications\Models\UserNotification::query()->where('user_id', $owner->id)->where('type', 'action.assigned')->exists()));

        $this->actingAsUser($owner)->getJson('/api/v1/actions?mine=1')->assertOk()->assertJsonCount(1, 'data');
        $this->postJson("/api/v1/actions/{$action}/transition", ['status' => 'in_progress'])->assertOk();
        $this->postJson("/api/v1/actions/{$action}/transition", ['status' => 'cancelled'])->assertStatus(409);
        $this->postJson("/api/v1/actions/{$action}/transition", ['status' => 'blocked'])->assertStatus(422);
        $this->postJson("/api/v1/actions/{$action}/transition", ['status' => 'blocked', 'note' => 'Waiting for the board from the vendor'])->assertOk()->assertJsonPath('data.blocked_reason', 'Waiting for the board from the vendor');
        $this->postJson("/api/v1/actions/{$action}/transition", ['status' => 'in_progress'])->assertOk();
        $this->post("/api/v1/actions/{$action}/comments", ['body' => 'Board mounted, photo attached', 'file' => UploadedFile::fake()->image('board.jpg', 200, 150)])->assertCreated()->assertJsonPath('data.kind', 'evidence');
        $this->postJson("/api/v1/actions/{$action}/transition", ['status' => 'completed', 'note' => 'Board installed'])->assertOk()->assertJsonPath('data.overdue', false);
        $this->assertSame(['status', 'status', 'status', 'evidence', 'status'], array_column($this->getJson("/api/v1/actions/{$action}/comments")->json('data'), 'kind'));
        $this->postJson("/api/v1/actions/{$action}/verify", ['validation_note' => 'Checked on site'])->assertForbidden();

        // Benefit: realised value needs evidence before verification.
        $benefit = $this->actingAsUser($this->manager)->postJson("/api/v1/actions/{$action}/benefits", ['description' => 'Filter change time', 'baseline' => 33, 'target' => 25, 'unit' => 's', 'annual_value' => 120000, 'currency' => 'INR'])
            ->assertCreated()->json('data.id');
        $this->patchJson("/api/v1/benefits/{$benefit}", ['realised' => 26, 'evidence_note' => 'Follow-up timing on 12 changes'])->assertOk();
        $this->postJson("/api/v1/benefits/{$benefit}/verify")->assertStatus(409)->assertJsonPath('error.code', 'evidence_required');
        $this->post("/api/v1/benefits/{$benefit}/evidence", ['file' => UploadedFile::fake()->createWithContent('timing.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF")])->assertOk()->assertJsonPath('data.has_evidence', true);
        $this->postJson("/api/v1/benefits/{$benefit}/verify")->assertOk()->assertJsonPath('data.verified', true);

        $this->postJson("/api/v1/actions/{$action}/verify", ['validation_note' => 'Checked on site'])->assertOk()->assertJsonPath('data.status', 'validated');
        $this->getJson("/api/v1/recommendations/{$rec}")->assertJsonPath('data.status', 'implemented')->assertJsonPath('data.human_approved', true);
        $this->postJson("/api/v1/actions/{$action}/close")->assertOk()->assertJsonPath('data.status', 'closed');

        // Dashboards show it.
        $exec = $this->getJson('/api/v1/dashboards/executive')->assertOk();
        $this->assertSame(1, $exec->json('data.actions.by_status.closed'));
        $this->assertSame('Filter element search adds delay', $exec->json('data.findings.major.0.title'));
        $this->assertEquals([['currency' => 'INR', 'expected_annual' => 120000, 'realised_annual' => 120000, 'count' => 1, 'verified' => 1]], $exec->json('data.benefits.by_currency'));
        $this->getJson("/api/v1/dashboards/projects/{$this->study->project_id}")->assertOk()->assertJsonPath('data.findings.total', 2);
        $this->getJson("/api/v1/dashboards/studies/{$this->study->id}")->assertOk()->assertJsonPath('data.results_visible', true);
    }

    public function test_viewers_see_published_items_only(): void
    {
        $draft = $this->finding($this->consultant);
        $approved = $this->finding($this->consultant, ['title' => 'Approved one']);
        $this->postJson("/api/v1/findings/{$approved}/evidence", ['type' => 'observation', 'reference_id' => $this->obsId])->assertCreated();
        $this->postJson("/api/v1/findings/{$approved}/submit")->assertOk();
        $this->actingAsUser($this->manager)->postJson("/api/v1/findings/{$approved}/review", ['decision' => 'approve'])->assertOk();
        $rec = $this->postJson("/api/v1/findings/{$approved}/recommendations", ['title' => 'Draft rec', 'rationale' => 'Pending approval'])->assertCreated()->json('data.id');

        $viewer = $this->makeUser($this->tenant, 'customer_viewer');
        $list = $this->actingAsUser($viewer)->getJson('/api/v1/findings')->assertOk();
        $this->assertSame([$approved], array_column($list->json('data'), 'id'));
        $this->getJson("/api/v1/findings/{$draft}")->assertForbidden();
        $this->getJson("/api/v1/findings/{$approved}")->assertOk()->assertJsonCount(0, 'data.recommendations');
        $this->getJson("/api/v1/recommendations/{$rec}")->assertForbidden();
        $this->getJson('/api/v1/recommendations')->assertJsonCount(0, 'data');
        $this->postJson('/api/v1/findings', ['study_id' => $this->study->id, 'title' => 'x', 'description' => 'y'])->assertForbidden();

        // Observers see only member studies; a non-member observer sees nothing.
        $observer = $this->makeUser($this->tenant, 'sme');
        $this->actingAsUser($observer)->getJson('/api/v1/findings')->assertJsonCount(0, 'data');
    }

    public function test_evidence_must_belong_to_the_study_and_isolation_holds(): void
    {
        $id = $this->finding($this->consultant);
        $other = $this->industryStudy($this->tenant, $this->admin, 'chemical', 'chem.filtration.change', 'time')['study'];
        $this->postJson("/api/v1/findings/{$id}/evidence", ['type' => 'observation', 'reference_id' => $other->id])->assertStatus(409)->assertJsonPath('error.code', 'evidence_out_of_scope');

        [, $rival] = $this->makeTenant('rival');
        $this->actingAsUser($rival)->getJson("/api/v1/findings/{$id}")->assertNotFound();
        $this->actingAsUser($rival)->getJson('/api/v1/findings')->assertJsonCount(0, 'data');
        $this->actingAsUser($rival)->getJson('/api/v1/dashboards/executive')->assertOk()->assertJsonPath('data.studies.total', 0);
    }

    public function test_overdue_is_derived_and_board_groups_by_status(): void
    {
        $id = $this->finding($this->consultant);
        $this->postJson("/api/v1/findings/{$id}/evidence", ['type' => 'observation', 'reference_id' => $this->obsId])->assertCreated();
        $this->postJson("/api/v1/findings/{$id}/submit")->assertOk();
        $this->actingAsUser($this->manager)->postJson("/api/v1/findings/{$id}/review", ['decision' => 'approve'])->assertOk();
        $rec = $this->postJson("/api/v1/findings/{$id}/recommendations", ['title' => 'Kit', 'rationale' => 'r'])->json('data.id');
        $this->actingAsUser($this->admin)->postJson("/api/v1/recommendations/{$rec}/approve", ['decision' => 'approve'])->assertOk();
        $this->postJson("/api/v1/recommendations/{$rec}/actions", ['title' => 'Late', 'owner_name' => 'Shift supervisor (client)', 'due_on' => today()->subDay()->toDateString()])->assertCreated();
        $this->postJson("/api/v1/recommendations/{$rec}/actions", ['title' => 'Future', 'owner_name' => 'Maintenance lead', 'due_on' => today()->addWeek()->toDateString()])->assertCreated();

        $board = $this->getJson('/api/v1/actions?view=board')->assertOk();
        $this->assertSame(2, $board->json('data.0.count'));
        $this->assertSame(1, $board->json('data.0.overdue'));
        $this->assertSame(1, $board->json('meta.overdue'));
        $this->getJson('/api/v1/actions?overdue=1')->assertJsonCount(1, 'data')->assertJsonPath('data.0.owner.name', 'Shift supervisor (client)');
        $this->assertSame(1, $this->inTenant($this->tenant, fn () => Action::query()->overdue()->count()));
    }
}
