<?php

namespace App\Modules\Platform\Console;

use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Incident response: sign everyone out of one workspace, or of the whole platform. */
final class RevokeSessionsCommand extends Command
{
    protected $signature = 'opexos:revoke-sessions {--workspace= : Workspace slug} {--all : Every workspace and the platform} {--reason= : Recorded in the audit log}';

    protected $description = 'Revoke sign-in sessions (tokens) — for a suspected token leak';

    public function handle(TenantContext $context, AuditLogger $audit): int
    {
        if (! $this->option('workspace') && ! $this->option('all')) {
            $this->error('Name a --workspace or use --all.');

            return self::INVALID;
        }
        $reason = $this->option('reason') ?: 'Revoked by an operator.';
        $query = DB::table('personal_access_tokens');
        $tenant = null;
        if ($slug = $this->option('workspace')) {
            $tenant = $context->runAsPlatform(fn () => Tenant::query()->where('slug', $slug)->first());
            if (! $tenant) {
                $this->error("No workspace {$slug}.");

                return self::FAILURE;
            }
            $query->where('tenant_id', $tenant->id);
        }
        $n = $query->delete();
        $meta = ['sessions' => $n, 'scope' => $tenant?->slug ?? 'all', 'reason' => $reason];
        $context->runAsPlatform(fn () => $audit->record('platform.sessions_revoked', null, null, null, $meta));
        if ($tenant) {
            $context->runAs($tenant, fn () => $audit->record('workspace.sessions_revoked', null, null, null, $meta));
        }
        $this->info("{$n} sessions revoked ({$meta['scope']}). People sign in again with their password.");

        return self::SUCCESS;
    }
}
