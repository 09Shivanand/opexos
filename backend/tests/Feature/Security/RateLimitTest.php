<?php

namespace Tests\Feature\Security;

use App\Modules\Identity\Models\User;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsStudies;
use Tests\TestCase;

/**
 * Budgets: general API per person and per workspace; capture separately (an offline device
 * replaying its queue must not lock its owner out of the rest of the app); bulk work tighter.
 */
class RateLimitTest extends TestCase
{
    use BuildsStudies;

    private Tenant $tenant;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->tenant, $this->admin] = $this->makeTenant('limits');
        config(['opexos.limits.api_per_user' => 5, 'opexos.limits.api_per_workspace' => 8, 'opexos.limits.capture_per_user' => 50, 'opexos.limits.heavy_per_user' => 2]);
    }

    public function test_general_budget_per_person_and_per_workspace(): void
    {
        $this->actingAsUser($this->admin);
        for ($i = 0; $i < 5; $i++) {
            $this->getJson('/api/v1/projects')->assertOk();
        }
        $this->getJson('/api/v1/projects')->assertStatus(429)->assertHeader('Retry-After');

        // A colleague has their own budget, until the workspace ceiling (8) is reached.
        $colleague = $this->makeUser($this->tenant, 'consultant');
        $this->actingAsUser($colleague);
        $codes = collect(range(1, 5))->map(fn () => $this->getJson('/api/v1/projects')->status());
        $this->assertSame([200, 200, 200, 429, 429], $codes->all(), 'five of eight used (a refused request costs nothing): three left for the workspace');

        // Another workspace is unaffected.
        [, $other] = $this->makeTenant('elsewhere');
        $this->actingAsUser($other)->getJson('/api/v1/projects')->assertOk();
    }

    public function test_capture_does_not_spend_the_general_budget(): void
    {
        $ctx = $this->industryStudy($this->tenant, $this->admin, 'chemical', 'chem.filtration.change', 'time_motion');
        $this->addStudyMember($this->tenant, $ctx['study'], $this->admin, 'lead');
        $node = collect($ctx['nodes'])->first(fn ($n) => $n->parent_id === $ctx['study']->process_node_id);
        $this->actingAsUser($this->admin);
        for ($i = 0; $i < 8; $i++) {
            $at = now()->subHours(2)->addMinutes($i)->toIso8601String();
            $this->postJson("/api/v1/studies/{$ctx['study']->id}/observations/batch", ['items' => [[
                'client_uuid' => (string) Str::uuid(), 'process_node_id' => $node->id, 'started_at' => $at, 'duration_ms' => 30000, 'submit' => true,
            ]]])->assertOk();
        }
        $this->getJson('/api/v1/projects')->assertOk();
    }

    public function test_bulk_work_has_a_tighter_budget(): void
    {
        $this->actingAsUser($this->admin);
        $this->getJson('/api/v1/ai/interactions/export')->assertOk();
        $this->getJson('/api/v1/ai/interactions/export')->assertOk();
        $this->getJson('/api/v1/ai/interactions/export')->assertStatus(429);
    }
}
