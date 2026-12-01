<?php

namespace App\Modules\System\Services;

use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Throwable;

/**
 * Platform-wide operational figures for metrics and the platform operations page. Aggregates
 * only: no workspace names, no personal data. Reads across workspaces in platform scope.
 */
final class OperationalStats
{
    public const QUEUES = ['default', 'reports', 'ai', 'aggregation', 'imports', 'notifications'];

    public function __construct(private readonly TenantContext $context) {}

    /** @return array<string, mixed> */
    public function collect(): array
    {
        // Aggregates across workspaces: the platform reads counts, never rows.
        return $this->context->runAsPlatform(fn () => [
            'version' => config('app.version'),
            'environment' => config('app.env'),
            'queue_connection' => config('queue.default'),
            'ai_paused' => \App\Modules\Intelligence\Services\AiGateway::paused(),
            'queues' => $this->queueDepths(),
            'failed_jobs' => ['total' => DB::table('failed_jobs')->count(), 'last_24h' => DB::table('failed_jobs')->where('failed_at', '>=', now()->subDay())->count()],
            'workspaces' => DB::table('tenants')->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')->map(fn ($n) => (int) $n)->all(),
            'observations_last_hour' => DB::table('observations')->where('created_at', '>=', now()->subHour())->count(),
            'ai' => [
                'requests_24h' => DB::table('ai_interactions')->where('created_at', '>=', now()->subDay())->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')->map(fn ($n) => (int) $n)->all(),
                'tokens_month' => (int) DB::table('ai_interactions')->where('created_at', '>=', now()->startOfMonth())->sum(DB::raw('coalesce(tokens_in, 0) + coalesce(tokens_out, 0)')),
                'cost_month' => round((float) DB::table('ai_interactions')->where('created_at', '>=', now()->startOfMonth())->sum('cost_estimate'), 4),
                'p95_latency_ms_24h' => (int) (DB::table('ai_interactions')->where('created_at', '>=', now()->subDay())->whereNotNull('latency_ms')
                    ->selectRaw('percentile_cont(0.95) within group (order by latency_ms) as p')->value('p') ?? 0),
            ],
            'reports' => [
                'runs_24h' => DB::table('report_runs')->where('created_at', '>=', now()->subDay())->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')->map(fn ($n) => (int) $n)->all(),
                'duration_seconds_24h' => (array) (DB::table('report_runs')->where('finished_at', '>=', now()->subDay())->whereNotNull('started_at')
                    ->selectRaw('percentile_cont(0.5) within group (order by extract(epoch from finished_at - started_at)) as p50, percentile_cont(0.95) within group (order by extract(epoch from finished_at - started_at)) as p95')
                    ->first() ?? []),
            ],
            'retention_and_deletion' => [
                'deletions_pending' => DB::table('tenant_deletions')->whereNull('purged_at')->whereNull('cancelled_at')->count(),
                'exports_running' => DB::table('workspace_exports')->whereIn('status', ['queued', 'running'])->count(),
            ],
        ]);
    }

    /** @return list<array{id: string, queue: string, job: string, failed_at: string, error: string}> */
    public function failedJobs(int $limit = 50): array
    {
        return $this->context->runAsPlatform(fn () => DB::table('failed_jobs')->orderByDesc('failed_at')->limit($limit)->get()->map(function ($j) {
            $payload = json_decode($j->payload, true) ?: [];

            return [
                'id' => $j->uuid, 'queue' => $j->queue, 'job' => class_basename($payload['displayName'] ?? 'unknown'),
                'failed_at' => (string) $j->failed_at,
                // First line only: the trace stays in the database and the logs.
                'error' => mb_strimwidth(strtok((string) $j->exception, "\n") ?: '', 0, 300, '…'),
            ];
        })->all());
    }

    /** @return array<string, int|null> */
    private function queueDepths(): array
    {
        $out = [];
        foreach (self::QUEUES as $q) {
            try {
                $out[$q] = match (config('queue.default')) {
                    'redis' => (int) Redis::connection(config('queue.connections.redis.connection', 'default'))->llen("queues:{$q}")
                        + (int) Redis::connection(config('queue.connections.redis.connection', 'default'))->zcard("queues:{$q}:delayed"),
                    'database' => DB::table(config('queue.connections.database.table', 'jobs'))->where('queue', $q)->count(),
                    default => 0,
                };
            } catch (Throwable) {
                $out[$q] = null;
            }
        }

        return $out;
    }
}
