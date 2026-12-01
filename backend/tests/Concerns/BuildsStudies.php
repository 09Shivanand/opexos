<?php

namespace Tests\Concerns;

use App\Modules\Configuration\Actions\ApplyIndustryTemplate;
use App\Modules\Configuration\Models\ClassificationScheme;
use App\Modules\Configuration\Models\ClassificationValue;
use App\Modules\Configuration\Services\TemplateRegistry;
use App\Modules\Engagement\Models\Project;
use App\Modules\Engagement\Models\Study;
use App\Modules\Engagement\Models\StudyMember;
use App\Modules\Identity\Models\User;
use App\Modules\Observation\Actions\CaptureObservation;
use App\Modules\Observation\Models\Observation;
use App\Modules\Organization\Models\Organization;
use App\Modules\Process\Actions\ImportProcessLibrary;
use App\Modules\Process\Models\ProcessNode;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Builds a realistic study through the production actions: industry template applied,
 * process library imported, project and study created, observations captured.
 */
trait BuildsStudies
{
    /**
     * @return array{org: Organization, project: Project, study: Study, nodes: array<string, ProcessNode>}
     */
    protected function industryStudy(Tenant $tenant, User $admin, string $template, string $libraryKey, string $method = 'time', array $settings = []): array
    {
        return $this->inTenant($tenant, function () use ($admin, $template, $libraryKey, $method, $settings) {
            $org = Organization::factory()->create();
            $registry = app(TemplateRegistry::class);
            $version = $this->context()->runAsPlatform(fn () => $registry->ensurePublished($template));
            app(ApplyIndustryTemplate::class)->handle($version, $admin, $org->id);
            $result = app(ImportProcessLibrary::class)->handle($version, $org->id, [$libraryKey]);
            $root = ProcessNode::query()->findOrFail($result['root_ids'][0]);
            $nodes = ProcessNode::query()->subtreeOf($root)->get()->keyBy('code')->all();

            $rootLevel = \App\Modules\Organization\Models\OrgLevelType::query()->where('allows_root', true)->orderBy('sort_order')->firstOrFail();
            $site = app(\App\Modules\Organization\Actions\CreateOrgUnit::class)->handle(['organization_id' => $org->id, 'level_type_id' => $rootLevel->id, 'code' => 'SITE-1', 'name' => 'Main site']);

            $project = Project::create(['organization_id' => $org->id, 'code' => 'P-'.Str::upper(Str::random(4)), 'name' => 'Improvement programme', 'manager_id' => $admin->id]);
            $project->forceFill(['status' => 'active'])->save();
            $study = Study::create(['project_id' => $project->id, 'code' => 'S-'.Str::upper(Str::random(4)), 'name' => $root->name.' study', 'method' => $method, 'org_unit_id' => $site->id, 'process_node_id' => $root->id, 'planned_observation_count' => 210, 'settings' => \App\Modules\Engagement\Support\StudySettings::validate($method, $settings)]);
            $study->forceFill(['status' => 'in_progress'])->save();

            return ['org' => $org, 'site' => $site, 'project' => $project, 'study' => $study, 'nodes' => $nodes];
        });
    }

    protected function addStudyMember(Tenant $tenant, Study $study, User $user, string $role = 'observer'): void
    {
        $this->inTenant($tenant, fn () => StudyMember::create(['study_id' => $study->id, 'user_id' => $user->id, 'role' => $role]));
    }

    /** Value id of a classification by scheme code and value code. */
    protected function classValue(Tenant $tenant, string $scheme, string $code): array
    {
        return $this->inTenant($tenant, function () use ($scheme, $code) {
            $s = ClassificationScheme::query()->where('code', $scheme)->orderByRaw("CASE WHEN template_key = 'generic' THEN 1 ELSE 0 END")
                ->whereHas('values', fn ($q) => $q->where('code', $code))->firstOrFail();

            return ['scheme_id' => $s->id, 'value_id' => ClassificationValue::query()->where('scheme_id', $s->id)->where('code', $code)->value('id')];
        });
    }

    /**
     * Capture one observation (submitted) through the production action.
     *
     * @param  array<string, mixed>  $extra
     */
    protected function observe(Tenant $tenant, Study $study, User $observer, ProcessNode $node, float $seconds, CarbonImmutable $at, array $extra = []): Observation
    {
        return $this->inTenant($tenant, function () use ($study, $observer, $node, $seconds, $at, $extra) {
            $ms = (int) round($seconds * 1000);
            $input = array_replace([
                'client_uuid' => (string) Str::uuid(),
                'process_node_id' => $node->id,
                'started_at' => $at->toIso8601String(),
                'ended_at' => $at->addMilliseconds($ms)->toIso8601String(),
                'duration_ms' => $ms,
                'submit' => true,
            ], $extra);

            return app(CaptureObservation::class)->handle($study->fresh(), $observer, $input)['observation'];
        });
    }
}
