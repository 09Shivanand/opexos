<?php

namespace App\Modules\Tenancy\Jobs;

use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Files\Services\TenantStorage;
use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Services\Notifier;
use App\Modules\Tenancy\Models\WorkspaceExport;
use App\Modules\Tenancy\Services\WorkspaceExporter;
use App\Support\Queue\TenantAware;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

final class BuildWorkspaceExport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 3600;

    public function __construct(public string $exportId, public string $tenantId)
    {
        $this->onQueue('reports');
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [new TenantAware];
    }

    public function handle(WorkspaceExporter $exporter, TenantStorage $storage, AuditLogger $audit, Notifier $notifier): void
    {
        $export = WorkspaceExport::query()->find($this->exportId);
        if (! $export || $export->status !== 'queued') {
            return;
        }
        $export->forceFill(['status' => 'running', 'started_at' => now()])->save();
        $by = $export->requested_by ? User::query()->find($export->requested_by) : null;

        try {
            $out = $exporter->build();
            $file = $storage->storeLocal($out['path'], 'workspace-export-'.now()->format('Ymd-His').'.zip', 'export');
            @unlink($out['path']);
            $export->forceFill([
                'status' => 'done', 'file_id' => $file->id, 'row_counts' => $out['row_counts'], 'file_count' => $out['file_count'],
                'finished_at' => now(), 'expires_at' => now()->addDays((int) config('opexos.exports.expire_after_days')),
            ])->save();
            $audit->record('workspace.export_built', null, null, ['export_id' => $export->id, 'rows' => array_sum($out['row_counts']), 'files' => $out['file_count'], 'bytes' => $file->size_bytes], actor: $by);
            if ($by) {
                $notifier->notify($by, 'export.ready', 'Your workspace export is ready', 'Download it from Security & data within '.config('opexos.exports.expire_after_days').' days.', '/settings/security');
            }
        } catch (Throwable $e) {
            Log::error('workspace export failed', ['export' => $export->id, 'exception' => $e]);
            $export->forceFill(['status' => 'failed', 'error' => 'The export could not be built. Try again or contact support.', 'finished_at' => now()])->save();
        }
    }
}
