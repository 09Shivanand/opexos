<?php

namespace App\Modules\Tenancy\Http\Controllers;

use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Files\Models\StoredFile;
use App\Modules\Files\Services\TenantStorage;
use App\Modules\Tenancy\Jobs\BuildWorkspaceExport;
use App\Modules\Tenancy\Models\WorkspaceExport;
use App\Support\Exceptions\DomainRuleViolation;
use App\Support\Http\ApiResponse;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Data portability: a tenant admin downloads everything the workspace holds. */
final class WorkspaceExportController
{
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission('workspace.manage'), 403);

        return ApiResponse::ok(WorkspaceExport::query()->latest()->limit(20)->get()->map(fn (WorkspaceExport $e) => self::present($e)));
    }

    public function store(Request $request, TenantContext $context, AuditLogger $audit): JsonResponse
    {
        abort_unless($request->user()->hasPermission('workspace.manage'), 403);
        if (WorkspaceExport::query()->whereIn('status', ['queued', 'running'])->exists()) {
            throw new DomainRuleViolation('An export is already being prepared.', 'export_in_progress');
        }
        $export = WorkspaceExport::create(['requested_by' => $request->user()->id]);
        $audit->record('workspace.export_requested', null, null, ['export_id' => $export->id]);
        BuildWorkspaceExport::dispatch($export->id, $context->requireId());

        return ApiResponse::ok(self::present($export->fresh()), 'The export is being prepared. You will be notified when it is ready.', status: 202);
    }

    public function download(Request $request, string $export, TenantStorage $storage, AuditLogger $audit): JsonResponse
    {
        abort_unless($request->user()->hasPermission('workspace.manage'), 403);
        $model = WorkspaceExport::query()->findOrFail($export);
        if ($model->status !== 'done' || ! $model->file_id || ($model->expires_at && $model->expires_at->isPast())) {
            throw new DomainRuleViolation('This export is not available for download.', 'export_unavailable');
        }
        $file = StoredFile::query()->findOrFail($model->file_id);
        $audit->record('workspace.export_downloaded', null, null, ['export_id' => $model->id, 'bytes' => $file->size_bytes]);

        return ApiResponse::ok(['url' => $storage->temporaryUrl($file, 10), 'name' => $file->original_name, 'size_bytes' => $file->size_bytes]);
    }

    /** @return array<string, mixed> */
    private static function present(WorkspaceExport $e): array
    {
        return [
            'id' => $e->id, 'status' => $e->status, 'requested_by' => $e->requested_by,
            'rows' => $e->row_counts ? array_sum($e->row_counts) : null, 'tables' => $e->row_counts ? count($e->row_counts) : null, 'files' => $e->file_count,
            'size_bytes' => $e->file_id ? StoredFile::query()->whereKey($e->file_id)->value('size_bytes') : null,
            'error' => $e->error, 'created_at' => $e->created_at?->toIso8601String(), 'finished_at' => $e->finished_at?->toIso8601String(),
            'expires_at' => $e->expires_at?->toIso8601String(),
        ];
    }
}
