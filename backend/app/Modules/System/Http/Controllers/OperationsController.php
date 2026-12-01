<?php

namespace App\Modules\System\Http\Controllers;

use App\Modules\Audit\Services\AuditLogger;
use App\Modules\System\Services\OperationalStats;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/** Platform operations: queue depth, failures and usage, with retry for failed jobs. */
final class OperationsController
{
    public function show(OperationalStats $stats): JsonResponse
    {
        return ApiResponse::ok($stats->collect() + ['failed' => $stats->failedJobs()]);
    }

    public function retry(Request $request, string $uuid, AuditLogger $audit): JsonResponse
    {
        abort_unless(DB::table('failed_jobs')->where('uuid', $uuid)->exists(), 404);
        Artisan::call('queue:retry', ['id' => [$uuid]]);
        $audit->record('platform.job_retried', null, null, null, ['job_uuid' => $uuid], $request->user());

        return ApiResponse::ok(null, 'The job was queued again.');
    }

    public function forget(Request $request, string $uuid, AuditLogger $audit): JsonResponse
    {
        abort_unless(DB::table('failed_jobs')->where('uuid', $uuid)->exists(), 404);
        Artisan::call('queue:forget', ['id' => $uuid]);
        $audit->record('platform.job_discarded', null, null, null, ['job_uuid' => $uuid], $request->user());

        return ApiResponse::ok(null, 'The failed job was discarded.');
    }

    public function pauseAi(Request $request, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate(['paused' => ['required', 'boolean'], 'reason' => ['nullable', 'string', 'max:300']]);
        Artisan::call('opexos:ai', ['action' => $data['paused'] ? 'pause' : 'resume', '--reason' => $data['reason'] ?? 'Paused from the platform status page.']);
        $audit->record($data['paused'] ? 'platform.ai_paused' : 'platform.ai_resumed', null, null, null, ['reason' => $data['reason'] ?? null], $request->user());

        return ApiResponse::ok(['paused' => \App\Modules\Intelligence\Services\AiGateway::paused()], $data['paused'] ? 'AI paused on the platform.' : 'AI resumed.');
    }
}
