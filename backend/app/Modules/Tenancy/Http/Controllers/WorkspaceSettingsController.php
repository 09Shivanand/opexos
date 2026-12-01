<?php

namespace App\Modules\Tenancy\Http\Controllers;

use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Tenancy\Http\Resources\TenantResource;
use App\Support\Http\ApiResponse;
use App\Support\Settings\WorkspaceSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class WorkspaceSettingsController
{
    public function show(Request $request, WorkspaceSettings $settings): JsonResponse
    {
        return ApiResponse::ok([
            'workspace' => (new TenantResource($settings->tenant()))->resolve($request),
            'security' => $settings->security(),
            'ai' => $settings->ai(),
            'reports' => $settings->reports(),
            'retention' => $settings->retention(),
            'limits' => ['max_token_ttl_minutes' => (int) config('opexos.auth.max_token_ttl_minutes'), 'min_password_length' => (int) config('opexos.auth.password_min_length'),
                'retention_minimums' => config('opexos.retention.minimums')],
        ]);
    }

    public function updateSecurity(Request $request, WorkspaceSettings $settings, AuditLogger $audit): JsonResponse
    {
        abort_unless($request->user()->hasPermission('workspace.manage'), 403);
        $data = $request->validate([
            'password_min_length' => ['sometimes', 'integer', 'min:'.config('opexos.auth.password_min_length'), 'max:128'],
            'token_ttl_minutes' => ['sometimes', 'integer', 'min:15', 'max:'.config('opexos.auth.max_token_ttl_minutes')],
            'idle_timeout_minutes' => ['sometimes', 'nullable', 'integer', 'min:5', 'max:1440'],
            'notify_new_device_login' => ['sometimes', 'boolean'],
            'allowed_email_domains' => ['sometimes', 'array', 'max:20'],
            'allowed_email_domains.*' => ['string', 'max:253', 'regex:/^[a-z0-9.-]+\.[a-z]{2,}$/i'],
            'show_operator_names' => ['sometimes', 'boolean'],
        ]);
        if (isset($data['allowed_email_domains'])) {
            $data['allowed_email_domains'] = array_values(array_unique(array_map('strtolower', $data['allowed_email_domains'])));
        }

        $old = $settings->security();
        $settings->update('security', $data);
        $audit->record('workspace.security_updated', null, array_intersect_key($old, $data), $data);

        return ApiResponse::ok($settings->security(), 'Security settings saved.');
    }

    public function updateRetention(Request $request, WorkspaceSettings $settings, AuditLogger $audit): JsonResponse
    {
        abort_unless($request->user()->hasPermission('workspace.manage'), 403);
        // Audit and AI history always have a period; the others may be kept indefinitely (null).
        $rules = [];
        foreach (config('opexos.retention.minimums') as $key => $min) {
            $nullable = in_array($key, ['audit_log_days', 'ai_interaction_days'], true) ? [] : ['nullable'];
            $rules[$key] = ['sometimes', ...$nullable, 'integer', "min:{$min}", 'max:36500'];
        }
        $data = $request->validate($rules, [], [
            'audit_log_days' => 'audit log', 'ai_interaction_days' => 'AI activity', 'notification_days' => 'notifications',
            'report_file_days' => 'report files', 'operator_name_days' => 'operator names',
        ]);

        $old = $settings->retention();
        $settings->update('retention', $data);
        $audit->record('workspace.retention_updated', null, array_intersect_key($old, $data), $data);

        return ApiResponse::ok($settings->retention(), 'Retention settings saved.');
    }
}
