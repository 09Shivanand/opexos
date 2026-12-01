<?php

namespace Tests\Feature\Tenancy;

use Carbon\CarbonImmutable;
use Tests\Concerns\BuildsStudies;
use Tests\TestCase;

class OnboardingTest extends TestCase
{
    use BuildsStudies;

    public function test_checklist_follows_what_exists(): void
    {
        [$tenant, $admin] = $this->makeTenant('newco');
        $this->actingAsUser($admin);
        $done = fn () => collect($this->getJson('/api/v1/workspace/onboarding')->assertOk()->json('data.steps'))->where('done', true)->pluck('key')->all();
        $this->assertSame([], $done(), 'a new workspace starts with nothing done');

        $ctx = $this->industryStudy($tenant, $admin, 'chemical', 'chem.filtration.change', 'time_motion');
        $this->assertEqualsCanonicalizing(['template', 'organization', 'processes', 'study'], $done());

        $node = collect($ctx['nodes'])->first(fn ($n) => $n->parent_id === $ctx['study']->process_node_id);
        $this->observe($tenant, $ctx['study'], $admin, $node, 30, CarbonImmutable::now()->subHour());
        $this->patchJson('/api/v1/workspace/branding', ['footer_text' => 'NewCo programme'])->assertOk();
        $this->patchJson('/api/v1/workspace/settings/retention', ['notification_days' => 90])->assertOk();
        $this->assertEqualsCanonicalizing(['template', 'organization', 'processes', 'study', 'observations', 'branding', 'security'], $done());

        $res = $this->getJson('/api/v1/workspace/onboarding')->json('data');
        $this->assertSame(7, $res['done']);
        $this->assertSame(9, $res['total']);
        $this->actingAsUser($this->makeUser($tenant, 'observer'))->getJson('/api/v1/workspace/onboarding')->assertForbidden();
    }
}
