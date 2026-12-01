<?php

namespace App\Modules\Tenancy\Services;

use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Files\Models\StoredFile;
use App\Modules\Files\Services\TenantStorage;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Settings\WorkspaceSettings;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * Applies a workspace's retention settings. Runs daily (opexos:apply-retention) and is safe to
 * repeat. Append-only history goes through opexos_purge_history(), which enforces its own
 * minimum periods in the database; everything else is ordinary deletes under RLS.
 */
final class RetentionService
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly WorkspaceSettings $settings,
        private readonly TenantStorage $storage,
        private readonly AuditLogger $audit,
    ) {}

    /** @return array<string, int> what was removed or anonymised */
    public function apply(Tenant $tenant): array
    {
        return $this->context->runAs($tenant, function () use ($tenant) {
            $r = $this->settings->retention($tenant);
            $before = fn (?int $days) => $days ? now()->subDays($days) : null;
            $done = [];

            foreach (['audit_logs' => 'audit_log_days', 'ai_interactions' => 'ai_interaction_days'] as $table => $key) {
                if ($cut = $before($r[$key])) {
                    $done[$table] = (int) DB::selectOne('select opexos_purge_history(?, ?) as n', [$table, $cut])->n;
                }
            }
            if ($cut = $before($r['notification_days'])) {
                $done['notifications'] = DB::table('user_notifications')->where('created_at', '<', $cut)->delete();
            }
            if ($cut = $before($r['report_file_days'])) {
                $done['report_files'] = $this->expireFiles(DB::table('report_runs')->whereNotNull('file_id')->where('finished_at', '<', $cut), 'report_runs');
            }
            // Workspace exports are short-lived whatever the settings say.
            $done['exports'] = $this->expireFiles(DB::table('workspace_exports')->whereNotNull('file_id')->where('expires_at', '<', now()), 'workspace_exports');

            if ($cut = $before($r['operator_name_days'])) {
                // Operators keep their code; the name goes once they have not been observed for the period.
                $done['operator_names'] = DB::table('operators')->whereNotNull('display_name')->where('updated_at', '<', $cut)
                    ->whereNotExists(fn ($q) => $q->from('observations')->whereColumn('observations.operator_id', 'operators.id')->where('observations.started_at', '>=', $cut))
                    ->update(['display_name' => null, 'updated_at' => now()]);
            }
            $done['password_reset_tokens'] = DB::table('password_reset_tokens')->where('created_at', '<', now()->subDay())->delete();

            $done = array_filter($done);
            if ($done) {
                $this->audit->record('workspace.retention_applied', null, null, $done, ['settings' => $r]);
            }

            return $done;
        });
    }

    private function expireFiles($query, string $table): int
    {
        $n = 0;
        foreach ($query->get(['id', 'file_id']) as $row) {
            if ($file = StoredFile::query()->find($row->file_id)) {
                $this->storage->delete($file);
            }
            DB::table($table)->where('id', $row->id)->update(['status' => 'expired', 'file_id' => null]);
            $n++;
        }

        return $n;
    }
}
