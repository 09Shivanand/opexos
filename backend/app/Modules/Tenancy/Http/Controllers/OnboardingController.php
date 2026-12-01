<?php

namespace App\Modules\Tenancy\Http\Controllers;

use App\Support\Http\ApiResponse;
use App\Support\Settings\WorkspaceSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * "Getting started" for a new workspace, computed from what exists — never ticked by hand,
 * so it cannot drift from reality. Mirrors docs/product/pilot-onboarding-checklist.md.
 */
final class OnboardingController
{
    public function __invoke(Request $request, WorkspaceSettings $settings): JsonResponse
    {
        abort_unless($request->user()->hasPermission('workspace.manage'), 403);
        $tenant = $settings->tenant();
        $count = fn (string $table, ?\Closure $where = null) => (int) ($where ? $where(DB::table($table)) : DB::table($table))->count();
        $s = $tenant->settings ?? [];

        $steps = [
            ['key' => 'template', 'title' => 'Apply your industry template', 'description' => 'Terminology, classifications, KPIs and a process library to start from.', 'path' => '/settings/templates',
                'done' => $count('tenant_template_applications', fn ($q) => $q->whereNotNull('organization_id')) > 0],  // the generic template is applied at provisioning, without an organization
            ['key' => 'organization', 'title' => 'Add the customer and its sites', 'description' => 'The organization and its sites, plants and areas where studies take place.', 'path' => '/organizations',
                'done' => $count('organizations') > 0 && $count('org_units') > 0],
            ['key' => 'people', 'title' => 'Invite the team', 'description' => 'Consultants, observers and the customer’s reviewers, each with the role they need.', 'path' => '/settings/users',
                'done' => $count('users') + $count('user_invitations', fn ($q) => $q->whereNull('accepted_at')->whereNull('revoked_at')->where('expires_at', '>', now())) >= 3],
            ['key' => 'master_data', 'title' => 'Load operators and shifts', 'description' => 'Operators by code (names are optional) and shift times; import from a spreadsheet.', 'path' => '/settings/master-data',
                'done' => $count('operators') > 0 && $count('shifts') > 0],
            ['key' => 'processes', 'title' => 'Define the processes to study', 'description' => 'Import from the industry library or add your own activities and elements.', 'path' => '/processes',
                'done' => $count('process_nodes') > 0],
            ['key' => 'branding', 'title' => 'Brand your reports', 'description' => 'Logo, colour and footer on every report.', 'path' => '/settings/branding',
                'done' => ! empty(array_filter(array_intersect_key($tenant->branding ?? [], array_flip(['logo_file_id', 'company_name', 'footer_text', 'primary_color']))))],
            ['key' => 'security', 'title' => 'Review sign-in and retention', 'description' => 'Session length, inactivity sign-out on shared tablets, how long records are kept.', 'path' => '/settings/security',
                'done' => isset($s['security']) || isset($s['retention'])],
            ['key' => 'study', 'title' => 'Start the first study', 'description' => 'A project, a study with an observer on the team, and data collection started.', 'path' => '/studies/new',
                'done' => $count('studies', fn ($q) => $q->whereNotIn('status', ['draft', 'planned', 'scheduled', 'cancelled'])) > 0],
            ['key' => 'observations', 'title' => 'Capture the first observations', 'description' => 'An observer times the first cycles on a phone or laptop, online or offline.', 'path' => '/studies',
                'done' => $count('observations', fn ($q) => $q->where('status', 'submitted')) > 0],
        ];

        return ApiResponse::ok([
            'steps' => $steps,
            'done' => count(array_filter($steps, fn ($x) => $x['done'])),
            'total' => count($steps),
        ]);
    }
}
