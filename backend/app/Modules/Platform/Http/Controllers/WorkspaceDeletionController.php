<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Modules\Platform\Services\WorkspaceDeletion;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Platform administration: request, cancel and list workspace deletions. */
final class WorkspaceDeletionController
{
    public function index(Request $request): JsonResponse
    {
        $rows = DB::table('tenant_deletions')->orderByDesc('requested_at')->orderByDesc('id')->limit(200)->get()
            ->map(fn ($d) => [
                'id' => $d->id, 'workspace_id' => $d->workspace_id, 'slug' => $d->slug, 'name' => $d->name, 'reason' => $d->reason,
                'requested_at' => $d->requested_at, 'purge_after' => $d->purge_after, 'cancelled_at' => $d->cancelled_at, 'purged_at' => $d->purged_at,
                'status' => $d->purged_at ? 'purged' : ($d->cancelled_at ? 'cancelled' : 'pending'),
                'rows_removed' => $d->row_counts ? array_sum(json_decode($d->row_counts, true)) : null, 'files_removed' => $d->files_removed,
            ]);

        return ApiResponse::ok($rows);
    }

    public function store(Request $request, string $tenant, WorkspaceDeletion $deletion): JsonResponse
    {
        $data = $request->validate(['confirm_slug' => ['required', 'string', 'max:63'], 'reason' => ['required', 'string', 'min:5', 'max:500']]);
        $model = Tenant::withTrashed()->findOrFail($tenant);
        $record = $deletion->request($model, $request->user(), $data['confirm_slug'], $data['reason']);

        return ApiResponse::ok(['status' => 'pending_deletion', 'purge_after' => $record->purge_after, 'deletion_id' => $record->id],
            'The workspace is closed and will be deleted permanently after '.\Carbon\CarbonImmutable::parse($record->purge_after)->toFormattedDayDateString().'.', status: 202);
    }

    public function destroy(Request $request, string $tenant, WorkspaceDeletion $deletion): JsonResponse
    {
        $model = Tenant::withTrashed()->findOrFail($tenant);
        $deletion->cancel($model, $request->user());

        return ApiResponse::ok(['status' => $model->fresh()->status], 'Deletion cancelled. The workspace is suspended until you reactivate it.');
    }
}
