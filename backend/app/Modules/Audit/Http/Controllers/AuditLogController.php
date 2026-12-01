<?php

namespace App\Modules\Audit\Http\Controllers;

use App\Modules\Audit\Http\Resources\AuditLogResource;
use App\Modules\Audit\Models\AuditLog;
use App\Support\Http\ApiResponse;
use App\Support\Http\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AuditLogController
{
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission('audit.view'), 403);

        $filters = $request->validate([
            'filter.event' => ['nullable', 'string', 'max:80'],
            'filter.actor_id' => ['nullable', 'uuid'],
            'filter.subject_type' => ['nullable', 'string', 'max:60'],
            'filter.subject_id' => ['nullable', 'uuid'],
            'filter.from' => ['nullable', 'date'],
            'filter.to' => ['nullable', 'date', 'after_or_equal:filter.from'],
        ])['filter'] ?? [];

        $query = AuditLog::query()
            ->when($filters['event'] ?? null, fn ($q, $v) => $q->where('event', 'like', str_replace(['%', '_'], ['\%', '\_'], $v).'%'))
            ->when($filters['actor_id'] ?? null, fn ($q, $v) => $q->where('actor_id', $v))
            ->when($filters['subject_type'] ?? null, fn ($q, $v) => $q->where('subject_type', $v))
            ->when($filters['subject_id'] ?? null, fn ($q, $v) => $q->where('subject_id', $v))
            ->when($filters['from'] ?? null, fn ($q, $v) => $q->where('created_at', '>=', $v))
            ->when($filters['to'] ?? null, fn ($q, $v) => $q->where('created_at', '<=', $v))
            ->orderByDesc('created_at')->orderByDesc('id');

        return ApiResponse::paginated(ListQuery::paginate($query, $request), AuditLogResource::class);
    }
}
