<?php

namespace App\Providers;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Identity\Models\PersonalAccessToken;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Policies\RolePolicy;
use App\Modules\Identity\Policies\UserPolicy;
use App\Modules\Organization\Models\Organization;
use App\Modules\Organization\Models\OrgLevelType;
use App\Modules\Organization\Models\OrgUnit;
use App\Modules\Organization\Policies\OrganizationPolicy;
use App\Modules\Organization\Policies\OrgLevelTypePolicy;
use App\Modules\Organization\Policies\OrgUnitPolicy;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One context per request / job; flushed between them.
        $this->app->scoped(TenantContext::class, fn ($app) => new TenantContext($app['db']->connection()));
        $this->app->scoped(\App\Support\Settings\WorkspaceSettings::class);
        $this->app->singleton(\App\Support\Errors\ErrorTracker::class);
        $this->app->bind(\App\Modules\Files\Services\VirusScanner::class, fn () => config('opexos.files.scanner') === 'clamav'
            ? new \App\Modules\Files\Services\ClamAvScanner(config('opexos.files.clamav.host'), (int) config('opexos.files.clamav.port'))
            : new \App\Modules\Files\Services\NullVirusScanner);
    }

    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());

        // Stable aliases in the database instead of PHP class names.
        Relation::enforceMorphMap([
            'tenant' => Tenant::class,
            'user' => User::class,
            'role' => Role::class,
            'audit_log' => AuditLog::class,
            'organization' => Organization::class,
            'org_level_type' => OrgLevelType::class,
            'org_unit' => OrgUnit::class,
            'user_invitation' => \App\Modules\Identity\Models\UserInvitation::class,
            'file' => \App\Modules\Files\Models\StoredFile::class,
            'equipment' => \App\Modules\Operations\Models\Equipment::class,
            'location' => \App\Modules\Operations\Models\Location::class,
            'process_map' => \App\Modules\Process\Models\ProcessMap::class,
            'opportunity' => \App\Modules\Improvement\Models\Opportunity::class,
            'action_comment' => \App\Modules\Improvement\Models\ActionComment::class,
            'team' => \App\Modules\Operations\Models\Team::class,
            'shift' => \App\Modules\Operations\Models\Shift::class,
            'operator' => \App\Modules\Operations\Models\Operator::class,
            'batch' => \App\Modules\Operations\Models\Batch::class,
            'classification_scheme' => \App\Modules\Configuration\Models\ClassificationScheme::class,
            'classification_value' => \App\Modules\Configuration\Models\ClassificationValue::class,
            'terminology' => \App\Modules\Configuration\Models\Terminology::class,
            'custom_field' => \App\Modules\Configuration\Models\CustomFieldDefinition::class,
            'project' => \App\Modules\Engagement\Models\Project::class,
            'project_member' => \App\Modules\Engagement\Models\ProjectMember::class,
            'project_milestone' => \App\Modules\Engagement\Models\ProjectMilestone::class,
            'study' => \App\Modules\Engagement\Models\Study::class,
            'study_member' => \App\Modules\Engagement\Models\StudyMember::class,
            'study_element' => \App\Modules\Engagement\Models\StudyElement::class,
            'process_level_type' => \App\Modules\Process\Models\ProcessLevelType::class,
            'process_node' => \App\Modules\Process\Models\ProcessNode::class,
            'observation' => \App\Modules\Observation\Models\Observation::class,
            'observation_session' => \App\Modules\Observation\Models\ObservationSession::class,
            'sampling_plan' => \App\Modules\Observation\Models\SamplingPlan::class,
            'kpi_definition' => \App\Modules\Kpi\Models\KpiDefinition::class,
            'report_template' => \App\Modules\Reporting\Models\ReportTemplate::class,
            'finding' => \App\Modules\Improvement\Models\Finding::class,
            'recommendation' => \App\Modules\Improvement\Models\Recommendation::class,
            'action' => \App\Modules\Improvement\Models\Action::class,
            'benefit' => \App\Modules\Improvement\Models\Benefit::class,
            'report_run' => \App\Modules\Reporting\Models\ReportRun::class,
            'report_narrative' => \App\Modules\Reporting\Models\ReportNarrative::class,
            'ai_interaction' => \App\Modules\Intelligence\Models\AiInteraction::class,
            'study_pattern' => \App\Modules\Analysis\Models\StudyPattern::class,
            'data_import' => \App\Modules\Operations\Models\DataImport::class,
        ]);

        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);

        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(Role::class, RolePolicy::class);
        Gate::policy(Organization::class, OrganizationPolicy::class);
        Gate::policy(OrgUnit::class, OrgUnitPolicy::class);
        Gate::policy(OrgLevelType::class, OrgLevelTypePolicy::class);
        Gate::policy(\App\Modules\Engagement\Models\Project::class, \App\Modules\Engagement\Policies\ProjectPolicy::class);
        Gate::policy(\App\Modules\Engagement\Models\Study::class, \App\Modules\Engagement\Policies\StudyPolicy::class);
        Gate::policy(\App\Modules\Process\Models\ProcessNode::class, \App\Modules\Process\Policies\ProcessNodePolicy::class);
        foreach (['Equipment', 'Location', 'Team', 'Shift', 'Operator', 'Batch'] as $m) {
            Gate::policy("App\\Modules\\Operations\\Models\\{$m}", "App\\Modules\\Operations\\Policies\\{$m}Policy");
        }

        RateLimiter::for('login', function (Request $request) {
            $workspace = (string) $request->header(config('opexos.tenancy.header'), '-');
            $email = mb_strtolower((string) $request->input('email'));

            return [
                Limit::perMinute(config('opexos.auth.login_attempts_per_minute'))->by("login:{$workspace}:{$email}:{$request->ip()}"),
                Limit::perMinute(30)->by('login-ip:'.$request->ip()),
            ];
        });

        // Per person, plus a ceiling per workspace so one compromised or runaway workspace
        // cannot starve the others (docs/security/threat-model.md, D-01).
        $tenantKey = fn () => $this->app->make(TenantContext::class)->id() ?? 'none';
        RateLimiter::for('api', fn (Request $request) => [
            Limit::perMinute((int) config('opexos.limits.api_per_user'))->by('api:'.($request->user()?->getAuthIdentifier() ?: $request->ip())),
            Limit::perMinute((int) config('opexos.limits.api_per_workspace'))->by('api-ws:'.$tenantKey()),
        ]);
        // Field capture (offline queues replaying, up to 200 rows per call) has its own budget
        // and is excluded from the general one.
        RateLimiter::for('capture', fn (Request $request) => Limit::perMinute((int) config('opexos.limits.capture_per_user'))->by('capture:'.($request->user()?->getAuthIdentifier() ?: $request->ip())));
        // Work that renders, exports or imports in bulk.
        RateLimiter::for('heavy', fn (Request $request) => [
            Limit::perMinute((int) config('opexos.limits.heavy_per_user'))->by('heavy:'.($request->user()?->getAuthIdentifier() ?: $request->ip())),
            Limit::perHour((int) config('opexos.limits.heavy_per_workspace_hour'))->by('heavy-ws:'.$tenantKey()),
        ]);

        // Never leak a tenant binding from one request/job into the next.
        $this->app->terminating(fn () => $this->app->resolved(TenantContext::class) ? $this->app->make(TenantContext::class)->clear() : null);
        // Workers start every job with no tenant; the job's TenantAware middleware binds its own.
        // (Not for the sync driver, which runs inside the dispatching request.)
        Event::listen(JobProcessing::class, function (JobProcessing $event) {
            if ($event->connectionName !== 'sync') {
                \Illuminate\Support\Facades\Context::add('job', $event->job->resolveName());
                $this->app->make(TenantContext::class)->clear();
            }
        });
    }
}
