<?php

use App\Modules\Audit\Http\Controllers\AuditLogController;
use App\Modules\Configuration\Http\Controllers\ClassificationController;
use App\Modules\Configuration\Http\Controllers\CustomFieldController;
use App\Modules\Configuration\Http\Controllers\TemplateController;
use App\Modules\Configuration\Http\Controllers\TerminologyController;
use App\Modules\Engagement\Http\Controllers\ProjectController;
use App\Modules\Engagement\Http\Controllers\StudyController;
use App\Modules\Files\Http\Controllers\FileDownloadController;
use App\Modules\Observation\Http\Controllers\ObservationController;
use App\Modules\Observation\Http\Controllers\StudyProgressController;
use App\Modules\Process\Http\Controllers\ProcessLevelTypeController;
use App\Modules\Process\Http\Controllers\ProcessNodeController;
use App\Modules\Process\Http\Controllers\StudyElementController;
use App\Modules\Identity\Http\Controllers\AccountController;
use App\Modules\Identity\Http\Controllers\AuthController;
use App\Modules\Identity\Http\Controllers\InvitationController;
use App\Modules\Notifications\Http\Controllers\NotificationController;
use App\Modules\Tenancy\Http\Controllers\WorkspaceSettingsController;
use App\Modules\Identity\Http\Controllers\RoleController;
use App\Modules\Identity\Http\Controllers\UserController;
use App\Modules\Identity\Http\Middleware\EnsureActiveUser;
use App\Modules\Identity\Http\Middleware\EnsurePlatformAdmin;
use App\Modules\Identity\Http\Middleware\EnsureTenantUser;
use App\Modules\Operations\Http\Controllers\BatchController;
use App\Modules\Operations\Http\Controllers\DataImportController;
use App\Modules\Operations\Http\Controllers\EquipmentController;
use App\Modules\Operations\Http\Controllers\OperatorController;
use App\Modules\Operations\Http\Controllers\ShiftController;
use App\Modules\Operations\Http\Controllers\TeamController;
use App\Modules\Organization\Http\Controllers\OrganizationController;
use App\Modules\Organization\Http\Controllers\OrgLevelTypeController;
use App\Modules\Organization\Http\Controllers\OrgUnitController;
use App\Modules\Platform\Http\Controllers\TenantController;
use App\Modules\Tenancy\Http\Middleware\BindTenantFromToken;
use App\Modules\Tenancy\Http\Resources\TenantResource;
use App\Support\Http\ApiResponse;
use App\Support\Tenancy\TenantContext;
use App\Modules\Improvement\Http\Controllers\ActionController;
use App\Modules\Improvement\Http\Controllers\BenefitController;
use App\Modules\Improvement\Http\Controllers\FindingController;
use App\Modules\Improvement\Http\Controllers\RecommendationController;
use App\Modules\Kpi\Http\Controllers\KpiDefinitionController;
use App\Modules\Kpi\Http\Controllers\KpiValueController;
use Illuminate\Support\Facades\Route;

/*
| /api/v1 — see docs/api/api-architecture.md
| Global API middleware (bootstrap/app.php): request id, JSON, security headers, requested-tenant.
*/

Route::prefix('v1')->group(function () {

    Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:login')->name('auth.login');

    // Public, per-workspace account flows (workspace from X-Tenant / subdomain).
    Route::middleware('throttle:login')->group(function () {
        Route::get('auth/invitations/{token}', [AccountController::class, 'showInvitation']);
        Route::post('auth/invitations/accept', [AccountController::class, 'acceptInvitation']);
        Route::post('auth/password/forgot', [AccountController::class, 'forgotPassword']);
        Route::post('auth/password/reset', [AccountController::class, 'resetPassword']);
    });

    // Signed, short-lived download links issued by TenantStorage (local/non-S3 disks).
    Route::get('files/{file}/download', FileDownloadController::class)->middleware('signed')->name('files.download');

    Route::middleware([BindTenantFromToken::class, 'auth:sanctum', EnsureActiveUser::class, 'throttle:api'])->group(function () {

        Route::get('auth/me', [AuthController::class, 'me'])->name('auth.me');
        Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
        Route::post('auth/logout-all', [AuthController::class, 'logoutAll'])->name('auth.logout-all');
        Route::put('auth/password', [AccountController::class, 'changePassword']);
        Route::get('auth/sessions', [AccountController::class, 'sessions']);
        Route::delete('auth/sessions/{id}', [AccountController::class, 'revokeSession']);

        // Workspace (tenant) routes
        Route::middleware(EnsureTenantUser::class)->group(function () {
            Route::get('workspace', fn (TenantContext $context) => ApiResponse::ok(new TenantResource($context->tenant())))->name('workspace.show');
            Route::get('workspace/settings', [WorkspaceSettingsController::class, 'show']);
            Route::patch('workspace/settings/security', [WorkspaceSettingsController::class, 'updateSecurity']);
            Route::get('workspace/onboarding', \App\Modules\Tenancy\Http\Controllers\OnboardingController::class);
            Route::patch('workspace/settings/retention', [WorkspaceSettingsController::class, 'updateRetention']);
            Route::get('workspace/exports', [\App\Modules\Tenancy\Http\Controllers\WorkspaceExportController::class, 'index']);
            Route::post('workspace/exports', [\App\Modules\Tenancy\Http\Controllers\WorkspaceExportController::class, 'store'])->middleware('throttle:heavy');
            Route::get('workspace/exports/{export}/download', [\App\Modules\Tenancy\Http\Controllers\WorkspaceExportController::class, 'download']);

            Route::get('notifications', [NotificationController::class, 'index']);
            Route::post('notifications/read-all', [NotificationController::class, 'readAll']);
            Route::post('notifications/{id}/read', [NotificationController::class, 'read']);

            Route::get('invitations', [InvitationController::class, 'index']);
            Route::post('invitations', [InvitationController::class, 'store']);
            Route::post('invitations/{invitation}/resend', [InvitationController::class, 'resend']);
            Route::delete('invitations/{invitation}', [InvitationController::class, 'destroy']);

            Route::get('users', [UserController::class, 'index']);
            Route::post('users', [UserController::class, 'store']);
            Route::get('users/{user}', [UserController::class, 'show']);
            Route::patch('users/{user}', [UserController::class, 'update']);
            Route::put('users/{user}/roles', [UserController::class, 'syncRoles']);

            Route::get('roles', [RoleController::class, 'index']);
            Route::put('roles/{role}/permissions', [RoleController::class, 'updatePermissions']);
            Route::get('permissions', [RoleController::class, 'permissions']);

            Route::get('audit-logs', [AuditLogController::class, 'index']);

            Route::apiResource('organizations', OrganizationController::class);
            Route::apiResource('org-level-types', OrgLevelTypeController::class)->except('show');
            Route::get('org-units/tree', [OrgUnitController::class, 'tree']);
            Route::apiResource('org-units', OrgUnitController::class);

            // Configuration & industry templates (phase 05)
            Route::get('templates', [TemplateController::class, 'index']);
            Route::post('templates/apply', [TemplateController::class, 'apply']);
            Route::get('templates/diff', [TemplateController::class, 'diff']);
            Route::get('templates/{code}/library', [TemplateController::class, 'library']);
            Route::post('process-library/import', [TemplateController::class, 'importLibrary']);
            Route::get('classifications', [ClassificationController::class, 'index']);
            Route::post('classifications', [ClassificationController::class, 'storeScheme']);
            Route::patch('classifications/{scheme}', [ClassificationController::class, 'updateScheme']);
            Route::post('classifications/{scheme}/values', [ClassificationController::class, 'storeValue']);
            Route::put('classifications/{scheme}/order', [ClassificationController::class, 'reorder']);
            Route::patch('classification-values/{value}', [ClassificationController::class, 'updateValue']);
            Route::delete('classification-values/{value}', [ClassificationController::class, 'destroyValue']);
            Route::get('terminology', [TerminologyController::class, 'index']);
            Route::put('terminology', [TerminologyController::class, 'update']);
            Route::get('custom-fields', [CustomFieldController::class, 'index']);
            Route::post('custom-fields', [CustomFieldController::class, 'store']);
            Route::patch('custom-fields/{field}', [CustomFieldController::class, 'update']);
            Route::delete('custom-fields/{field}', [CustomFieldController::class, 'destroy']);

            // Operational context (phase 03)
            Route::get('shifts/resolve', [ShiftController::class, 'resolve']);
            Route::apiResource('equipment', EquipmentController::class);
            Route::apiResource('locations', \App\Modules\Operations\Http\Controllers\LocationController::class);
            Route::apiResource('teams', TeamController::class);
            Route::apiResource('shifts', ShiftController::class);
            Route::apiResource('operators', OperatorController::class);
            Route::apiResource('batches', BatchController::class);
            Route::get('imports/templates', [DataImportController::class, 'templates']);
            Route::get('imports', [DataImportController::class, 'index']);
            Route::post('imports', [DataImportController::class, 'store'])->middleware('throttle:heavy');
            Route::get('imports/{import}', [DataImportController::class, 'show']);
            Route::post('imports/{import}/commit', [DataImportController::class, 'commit'])->middleware('throttle:heavy');
            Route::get('imports/{import}/errors.csv', [DataImportController::class, 'errors']);

            // Methodology registry (Phase 1 Study Engine)
            Route::get('methodologies', [\App\Modules\Methodology\Http\Controllers\MethodologyController::class, 'index']);
            Route::get('methodologies/{key}', [\App\Modules\Methodology\Http\Controllers\MethodologyController::class, 'show']);

            // Projects & studies (phase 04)
            Route::apiResource('projects', ProjectController::class);
            Route::post('projects/{project}/transition', [ProjectController::class, 'transition']);
            Route::put('projects/{project}/members', [ProjectController::class, 'members']);
            Route::post('projects/{project}/milestones', [ProjectController::class, 'storeMilestone']);
            Route::patch('projects/{project}/milestones/{milestone}', [ProjectController::class, 'updateMilestone']);
            Route::delete('projects/{project}/milestones/{milestone}', [ProjectController::class, 'destroyMilestone']);
            Route::get('projects/{project}/activity', [ProjectController::class, 'activity']);
            Route::apiResource('studies', StudyController::class);
            Route::post('studies/{study}/transition', [StudyController::class, 'transition']);
            Route::put('studies/{study}/members', [StudyController::class, 'members']);
            Route::put('studies/{study}/batches', [StudyController::class, 'batches']);

            // Process maps (phase 06)
            Route::apiResource('process-level-types', ProcessLevelTypeController::class)->except('show');
            Route::get('process-nodes/tree', [ProcessNodeController::class, 'treeView']);
            Route::apiResource('process-nodes', ProcessNodeController::class);
            Route::get('studies/{study}/elements', [StudyElementController::class, 'index']);
            Route::post('studies/{study}/elements', [StudyElementController::class, 'store']);
            Route::post('study-elements/{element}/promote', [StudyElementController::class, 'promote']);
            Route::get('process-maps', [\App\Modules\Process\Http\Controllers\ProcessMapController::class, 'index']);
            Route::post('process-maps', [\App\Modules\Process\Http\Controllers\ProcessMapController::class, 'store']);
            Route::get('process-maps/{map}', [\App\Modules\Process\Http\Controllers\ProcessMapController::class, 'show']);
            Route::put('process-maps/{map}', [\App\Modules\Process\Http\Controllers\ProcessMapController::class, 'update']);
            Route::delete('process-maps/{map}', [\App\Modules\Process\Http\Controllers\ProcessMapController::class, 'destroy']);
            Route::post('process-maps/{map}/publish', [\App\Modules\Process\Http\Controllers\ProcessMapController::class, 'publish']);
            Route::get('studies/{study}/process-map', [\App\Modules\Process\Http\Controllers\ProcessMapController::class, 'forStudy']);

            // Observation engine (phase 07)
            Route::post('studies/{study}/sessions', [ObservationController::class, 'openSession']);
            Route::get('studies/{study}/sessions', [ObservationController::class, 'sessions']);
            Route::post('sessions/{session}/submit', [ObservationController::class, 'submitSession']);
            Route::post('studies/{study}/observations', [ObservationController::class, 'store'])->withoutMiddleware('throttle:api')->middleware('throttle:capture');
            Route::post('studies/{study}/observations/batch', [ObservationController::class, 'batch'])->withoutMiddleware('throttle:api')->middleware('throttle:capture');
            Route::get('studies/{study}/observations', [ObservationController::class, 'index']);
            Route::get('studies/{study}/progress', [StudyProgressController::class, 'progress']);
            Route::get('studies/{study}/sampling-plan', [StudyProgressController::class, 'samplingPlan']);
            Route::post('studies/{study}/sampling-plan', [StudyProgressController::class, 'createSamplingPlan']);
            Route::get('observations/{observation}', [ObservationController::class, 'show']);
            Route::patch('observations/{observation}', [ObservationController::class, 'update']);
            Route::delete('observations/{observation}', [ObservationController::class, 'destroy']);
            Route::post('observations/{observation}/correct', [ObservationController::class, 'correct']);
            Route::post('observations/{observation}/void', [ObservationController::class, 'void']);
            Route::post('observations/{observation}/quality', [ObservationController::class, 'quality']);
            Route::post('observations/{observation}/attachments', [ObservationController::class, 'attach']);
            Route::get('observation-attachments/{attachment}/url', [ObservationController::class, 'attachmentUrl']);

            // Analysis (phase 08)
            Route::post('studies/{study}/analysis/recompute', [\App\Modules\Analysis\Http\Controllers\AnalysisController::class, 'recompute']);
            Route::get('studies/{study}/analysis/{kind}', [\App\Modules\Analysis\Http\Controllers\AnalysisController::class, 'show']);
            Route::get('process-nodes/{node}/standard-times', [\App\Modules\Analysis\Http\Controllers\StandardTimeController::class, 'index']);
            Route::post('process-nodes/{node}/standard-times', [\App\Modules\Analysis\Http\Controllers\StandardTimeController::class, 'store']);

            // KPIs (phase 09)
            Route::get('kpi-language', [KpiDefinitionController::class, 'language']);
            Route::post('kpi-definitions/validate', [KpiDefinitionController::class, 'validateFormula']);
            Route::post('kpi-definitions/preview', [KpiDefinitionController::class, 'preview']);
            Route::apiResource('kpi-definitions', KpiDefinitionController::class);
            Route::get('studies/{study}/kpis', [KpiValueController::class, 'study']);
            Route::get('projects/{project}/kpis', [KpiValueController::class, 'project']);

            // Improvement loop (phase 09)
            Route::apiResource('findings', FindingController::class);
            Route::post('findings/{finding}/evidence', [FindingController::class, 'addEvidence']);
            Route::delete('finding-evidence/{evidence}', [FindingController::class, 'removeEvidence']);
            Route::post('findings/{finding}/submit', [FindingController::class, 'submit']);
            Route::post('findings/{finding}/review', [FindingController::class, 'review']);
            Route::post('findings/{finding}/close', [FindingController::class, 'close']);
            Route::post('findings/{finding}/recommendations', [RecommendationController::class, 'store']);
            Route::get('findings/{finding}/opportunities', [\App\Modules\Improvement\Http\Controllers\OpportunityController::class, 'index']);
            Route::post('findings/{finding}/opportunities', [\App\Modules\Improvement\Http\Controllers\OpportunityController::class, 'store']);
            Route::patch('opportunities/{opportunity}', [\App\Modules\Improvement\Http\Controllers\OpportunityController::class, 'update']);
            Route::delete('opportunities/{opportunity}', [\App\Modules\Improvement\Http\Controllers\OpportunityController::class, 'destroy']);
            Route::apiResource('recommendations', RecommendationController::class)->except('store');
            Route::post('recommendations/{recommendation}/review', [RecommendationController::class, 'review']);
            Route::post('recommendations/{recommendation}/approve', [RecommendationController::class, 'approve']);
            Route::post('recommendations/{recommendation}/actions', [ActionController::class, 'store']);
            Route::apiResource('actions', ActionController::class)->except('store');
            Route::post('actions/{action}/transition', [ActionController::class, 'transition']);
            Route::post('actions/{action}/verify', [ActionController::class, 'verify']);
            Route::post('actions/{action}/close', [ActionController::class, 'close']);
            Route::get('actions/{action}/comments', [ActionController::class, 'comments']);
            Route::post('actions/{action}/comments', [ActionController::class, 'addComment']);
            Route::get('action-comments/{comment}/file', [ActionController::class, 'commentFileUrl']);
            Route::post('actions/{action}/benefits', [BenefitController::class, 'store']);
            Route::patch('benefits/{benefit}', [BenefitController::class, 'update']);
            Route::delete('benefits/{benefit}', [BenefitController::class, 'destroy']);
            Route::post('benefits/{benefit}/evidence', [BenefitController::class, 'evidence']);
            Route::post('benefits/{benefit}/verify', [BenefitController::class, 'verify']);

            // Reporting (phase 10)
            Route::get('report-templates', [\App\Modules\Reporting\Http\Controllers\ReportController::class, 'templates']);
            Route::patch('report-templates/{id}', [\App\Modules\Reporting\Http\Controllers\ReportController::class, 'updateTemplate']);
            foreach (['studies' => 'study', 'projects' => 'project'] as $plural => $scope) {
                Route::get("{$plural}/{id}/reports", [\App\Modules\Reporting\Http\Controllers\ReportController::class, 'index'])->defaults('scopeType', $scope);
                Route::post("{$plural}/{id}/reports", [\App\Modules\Reporting\Http\Controllers\ReportController::class, 'generate'])->middleware('throttle:heavy')->defaults('scopeType', $scope);
                Route::get("{$plural}/{id}/narratives", [\App\Modules\Reporting\Http\Controllers\NarrativeController::class, 'index'])->defaults('scopeType', $scope);
                Route::put("{$plural}/{id}/narratives/{section}", [\App\Modules\Reporting\Http\Controllers\NarrativeController::class, 'save'])->defaults('scopeType', $scope);
            }
            Route::post('report-narratives/{narrative}/approve', [\App\Modules\Reporting\Http\Controllers\NarrativeController::class, 'approve']);
            Route::get('report-runs/{run}', [\App\Modules\Reporting\Http\Controllers\ReportController::class, 'show']);
            Route::get('report-runs/{run}/download', [\App\Modules\Reporting\Http\Controllers\ReportController::class, 'download']);
            Route::post('report-runs/{run}/retry', [\App\Modules\Reporting\Http\Controllers\ReportController::class, 'retry']);
            Route::get('workspace/branding', [\App\Modules\Reporting\Http\Controllers\BrandingController::class, 'show']);
            Route::patch('workspace/branding', [\App\Modules\Reporting\Http\Controllers\BrandingController::class, 'update']);
            Route::post('workspace/branding/logo', [\App\Modules\Reporting\Http\Controllers\BrandingController::class, 'logo']);
            Route::delete('workspace/branding/logo', [\App\Modules\Reporting\Http\Controllers\BrandingController::class, 'removeLogo']);
            Route::get('workspace/branding/logo', [\App\Modules\Reporting\Http\Controllers\BrandingController::class, 'logoUrl']);

            // Patterns and AI (phase 11)
            Route::get('studies/{study}/patterns', [\App\Modules\Analysis\Http\Controllers\PatternController::class, 'index']);
            Route::post('study-patterns/{pattern}/dismiss', [\App\Modules\Analysis\Http\Controllers\PatternController::class, 'dismiss']);
            Route::post('study-patterns/{pattern}/reopen', [\App\Modules\Analysis\Http\Controllers\PatternController::class, 'reopen']);
            Route::get('ai/status', [\App\Modules\Intelligence\Http\Controllers\AiController::class, 'status']);
            Route::patch('workspace/ai', [\App\Modules\Intelligence\Http\Controllers\AiController::class, 'updateSettings']);
            Route::get('ai/interactions/export', [\App\Modules\Intelligence\Http\Controllers\AiController::class, 'export'])->middleware('throttle:heavy');
            Route::get('ai/interactions', [\App\Modules\Intelligence\Http\Controllers\AiController::class, 'interactions']);
            Route::get('ai/interactions/{id}', [\App\Modules\Intelligence\Http\Controllers\AiController::class, 'show']);
            Route::post('studies/{study}/ai/classifications', [\App\Modules\Intelligence\Http\Controllers\AiController::class, 'classifications'])->middleware('throttle:heavy');
            Route::post('studies/{study}/ai/patterns', [\App\Modules\Intelligence\Http\Controllers\AiController::class, 'patterns'])->middleware('throttle:heavy');
            Route::post('studies/{study}/ai/findings', [\App\Modules\Intelligence\Http\Controllers\AiController::class, 'findings'])->middleware('throttle:heavy');
            Route::post('findings/{finding}/ai/recommendations', [\App\Modules\Intelligence\Http\Controllers\AiController::class, 'recommendations'])->middleware('throttle:heavy');
            Route::post('studies/{id}/ai/narratives', [\App\Modules\Intelligence\Http\Controllers\AiController::class, 'narratives'])->middleware('throttle:heavy')->defaults('scopeType', 'study');
            Route::post('projects/{id}/ai/narratives', [\App\Modules\Intelligence\Http\Controllers\AiController::class, 'narratives'])->middleware('throttle:heavy')->defaults('scopeType', 'project');
            Route::get('studies/{study}/ai-suggestions', [\App\Modules\Observation\Http\Controllers\AiSuggestionController::class, 'index']);
            Route::post('studies/{study}/ai-suggestions/review', [\App\Modules\Observation\Http\Controllers\AiSuggestionController::class, 'batch']);
            Route::post('ai-suggestions/{suggestion}/review', [\App\Modules\Observation\Http\Controllers\AiSuggestionController::class, 'review']);

            // Dashboards (phase 09)
            Route::get('dashboards/executive', [\App\Modules\Dashboard\Http\Controllers\DashboardController::class, 'executive']);
            Route::get('dashboards/consultant', [\App\Modules\Dashboard\Http\Controllers\DashboardController::class, 'consultant']);
            Route::get('dashboards/sites/{orgUnit}', [\App\Modules\Dashboard\Http\Controllers\DashboardController::class, 'site']);
            Route::get('dashboards/projects/{project}', [\App\Modules\Dashboard\Http\Controllers\DashboardController::class, 'project']);
            Route::get('dashboards/studies/{study}', [\App\Modules\Dashboard\Http\Controllers\DashboardController::class, 'study']);
        });

        // Platform administration
        Route::prefix('platform')->middleware(EnsurePlatformAdmin::class)->group(function () {
            Route::get('tenants', [TenantController::class, 'index']);
            Route::post('tenants', [TenantController::class, 'store']);
            Route::patch('tenants/{tenant}', [TenantController::class, 'update']);
            Route::post('tenants/{tenant}/deletion', [\App\Modules\Platform\Http\Controllers\WorkspaceDeletionController::class, 'store']);
            Route::delete('tenants/{tenant}/deletion', [\App\Modules\Platform\Http\Controllers\WorkspaceDeletionController::class, 'destroy']);
            Route::get('operations', [\App\Modules\System\Http\Controllers\OperationsController::class, 'show']);
            Route::post('operations/ai-pause', [\App\Modules\System\Http\Controllers\OperationsController::class, 'pauseAi']);
            Route::post('operations/failed-jobs/{uuid}/retry', [\App\Modules\System\Http\Controllers\OperationsController::class, 'retry']);
            Route::delete('operations/failed-jobs/{uuid}', [\App\Modules\System\Http\Controllers\OperationsController::class, 'forget']);
            Route::get('workspace-deletions', [\App\Modules\Platform\Http\Controllers\WorkspaceDeletionController::class, 'index']);
        });
    });
});
