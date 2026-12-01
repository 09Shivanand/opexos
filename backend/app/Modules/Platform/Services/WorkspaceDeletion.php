<?php

namespace App\Modules\Platform\Services;

use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Identity\Models\User;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Exceptions\DomainRuleViolation;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Deleting a workspace happens in two steps (docs/security/data-protection.md):
 *
 *  1. request — platform administrator, typed confirmation of the slug, reason. The workspace
 *     is closed at once (status pending_deletion, every session revoked, nobody can sign in)
 *     and a permanent deletion record is written; the database sets the earliest purge date
 *     (grace period, never less than 7 days).
 *  2. purge — the daily job removes every row of the workspace through the owner-only
 *     function opexos_purge_tenant() and then its files; the record keeps what was removed.
 *
 * Until the purge, the request can be cancelled; the workspace comes back suspended so that a
 * platform administrator reactivates it deliberately.
 */
final class WorkspaceDeletion
{
    public function __construct(private readonly AuditLogger $audit, private readonly TenantContext $context) {}

    public function request(Tenant $tenant, User $by, string $confirmSlug, ?string $reason): object
    {
        if ($confirmSlug !== $tenant->slug) {
            throw ValidationException::withMessages(['confirm_slug' => ['Type the workspace address exactly to confirm.']]);
        }
        if ($tenant->status === Tenant::STATUS_PENDING_DELETION || $this->open($tenant->id)) {
            throw new DomainRuleViolation('This workspace is already scheduled for deletion.', 'already_pending');
        }

        return DB::transaction(function () use ($tenant, $by, $reason) {
            $id = (string) Str::uuid7();
            DB::table('tenant_deletions')->insert([
                'id' => $id, 'workspace_id' => $tenant->id, 'slug' => $tenant->slug, 'name' => $tenant->name,
                'requested_by' => $by->id, 'reason' => $reason, 'requested_at' => now(),
                'purge_after' => now()->addDays((int) config('opexos.workspace_deletion.grace_days')),
            ]);
            $old = ['status' => $tenant->status];
            $tenant->forceFill(['status' => Tenant::STATUS_PENDING_DELETION])->save();
            $tenant->delete();   // soft: hidden from sign-in and every workspace lookup
            DB::table('personal_access_tokens')->where('tenant_id', $tenant->id)->delete();

            $record = DB::table('tenant_deletions')->find($id);
            $meta = ['tenant_id' => $tenant->id, 'slug' => $tenant->slug, 'purge_after' => $record->purge_after, 'reason' => $reason];
            $this->audit->record('platform.workspace_deletion_requested', null, $old, ['status' => 'pending_deletion'], $meta, $by);
            $this->context->runAs($tenant, fn () => $this->audit->record('workspace.deletion_requested', null, $old, ['status' => 'pending_deletion'], $meta, $by));

            return $record;
        });
    }

    public function cancel(Tenant $tenant, User $by): void
    {
        $open = $this->open($tenant->id) ?? throw new DomainRuleViolation('There is no deletion request to cancel.', 'not_pending', 409);
        DB::transaction(function () use ($tenant, $by, $open) {
            DB::table('tenant_deletions')->where('id', $open->id)->update(['cancelled_at' => now(), 'cancelled_by' => $by->id]);
            $tenant->restore();
            $tenant->forceFill(['status' => Tenant::STATUS_SUSPENDED])->save();
            $meta = ['tenant_id' => $tenant->id, 'slug' => $tenant->slug, 'deletion_id' => $open->id];
            $this->audit->record('platform.workspace_deletion_cancelled', null, ['status' => 'pending_deletion'], ['status' => 'suspended'], $meta, $by);
            $this->context->runAs($tenant, fn () => $this->audit->record('workspace.deletion_cancelled', null, ['status' => 'pending_deletion'], ['status' => 'suspended'], $meta, $by));
        });
    }

    public function open(string $tenantId): ?object
    {
        return DB::table('tenant_deletions')->where('workspace_id', $tenantId)->whereNull('cancelled_at')->whereNull('purged_at')->first();
    }

    /**
     * Purge every request whose waiting period has passed.
     *
     * @return list<array{slug: string, rows: int, files: int}|array{slug: string, error: string}>
     */
    public function purgeDue(): array
    {
        $due = DB::table('tenant_deletions')->whereNull('cancelled_at')->whereNull('purged_at')->where('purge_after', '<=', now())->orderBy('purge_after')->get();
        $done = [];
        foreach ($due as $d) {
            try {
                $counts = DB::transaction(fn () => json_decode(DB::selectOne('select opexos_purge_tenant(?) as c', [$d->id])->c, true));
                $files = $this->removeFiles($d->workspace_id);
                DB::table('tenant_deletions')->where('id', $d->id)->update(['files_removed' => $files]);
                $rows = array_sum($counts);
                $this->context->runAsPlatform(fn () => $this->audit->record('platform.workspace_purged', null, null, null,
                    ['tenant_id' => $d->workspace_id, 'slug' => $d->slug, 'rows' => $rows, 'files' => $files, 'deletion_id' => $d->id]));
                $done[] = ['slug' => $d->slug, 'rows' => $rows, 'files' => $files];
            } catch (Throwable $e) {
                Log::error('workspace purge failed', ['deletion' => $d->id, 'exception' => $e]);
                $done[] = ['slug' => $d->slug, 'error' => $e->getMessage()];
            }
        }

        return $done;
    }

    /** Every object under tenants/{id}/ on every configured disk the platform writes to. */
    private function removeFiles(string $tenantId): int
    {
        $count = 0;
        foreach (array_unique([config('filesystems.default'), 'local']) as $disk) {
            $fs = Storage::disk($disk);
            $prefix = "tenants/{$tenantId}";
            $count += count($fs->allFiles($prefix));
            $fs->deleteDirectory($prefix);
        }

        return $count;
    }
}
