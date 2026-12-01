<?php

namespace App\Modules\System\Http\Controllers;

use App\Modules\System\Services\OperationalStats;
use App\Modules\System\Services\RequestMetrics;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Prometheus text exposition at /metrics. Disabled (404) unless METRICS_TOKEN is set; the
 * scraper sends it as a bearer token. Aggregates only — no workspace or person labels.
 */
final class MetricsController
{
    public function __invoke(Request $request, RequestMetrics $requests, OperationalStats $stats): Response
    {
        $token = (string) config('opexos.metrics.token');
        abort_if($token === '', 404);
        abort_unless(hash_equals($token, (string) $request->bearerToken()), 401);

        $s = $stats->collect();
        $out = [];
        $metric = function (string $name, string $type, string $help, array $samples) use (&$out) {
            $out[] = "# HELP {$name} {$help}";
            $out[] = "# TYPE {$name} {$type}";
            foreach ($samples as [$labels, $value]) {
                $l = $labels ? '{'.implode(',', array_map(fn ($k, $v) => $k.'="'.addcslashes((string) $v, "\"\\\n").'"', array_keys($labels), $labels)).'}' : '';
                $out[] = "{$name}{$l} ".(is_float($value) ? rtrim(rtrim(sprintf('%.6F', $value), '0'), '.') : $value);
            }
        };

        $metric('opexos_build_info', 'gauge', 'Release and environment.', [[['version' => $s['version'], 'environment' => $s['environment']], 1]]);

        $series = $requests->snapshot();
        $out[] = '# HELP opexos_http_request_duration_seconds API request latency by route group and status class.';
        $out[] = '# TYPE opexos_http_request_duration_seconds histogram';
        foreach ($series as $r) {
            $labels = 'group="'.$r['group'].'",status="'.$r['status'].'"';
            foreach ($r['buckets'] as $le => $n) {
                $out[] = "opexos_http_request_duration_seconds_bucket{{$labels},le=\"{$le}\"} {$n}";
            }
            $out[] = "opexos_http_request_duration_seconds_sum{{$labels}} ".$r['sum'];
            $out[] = "opexos_http_request_duration_seconds_count{{$labels}} ".$r['count'];
        }

        $metric('opexos_queue_depth', 'gauge', 'Jobs waiting per queue.', array_map(fn ($q, $n) => [['queue' => $q], $n ?? 0], array_keys($s['queues']), $s['queues']));
        $metric('opexos_failed_jobs', 'gauge', 'Jobs in failed_jobs.', [[['window' => 'all'], $s['failed_jobs']['total']], [['window' => '24h'], $s['failed_jobs']['last_24h']]]);
        $metric('opexos_workspaces', 'gauge', 'Workspaces by status.', array_map(fn ($st, $n) => [['status' => $st], $n], array_keys($s['workspaces']), $s['workspaces']));
        $metric('opexos_observations_captured_last_hour', 'gauge', 'Observations stored in the last hour.', [[[], $s['observations_last_hour']]]);
        $metric('opexos_ai_requests_24h', 'gauge', 'AI requests in the last 24 hours by outcome.', array_map(fn ($st, $n) => [['status' => $st], $n], array_keys($s['ai']['requests_24h']), $s['ai']['requests_24h']));
        $metric('opexos_ai_tokens_month', 'gauge', 'AI tokens used this month (all workspaces).', [[[], $s['ai']['tokens_month']]]);
        $metric('opexos_ai_cost_month', 'gauge', 'Estimated AI cost this month.', [[[], (float) $s['ai']['cost_month']]]);
        $metric('opexos_ai_latency_p95_ms_24h', 'gauge', 'AI request latency, 95th percentile, last 24 hours.', [[[], $s['ai']['p95_latency_ms_24h']]]);
        $metric('opexos_report_runs_24h', 'gauge', 'Report runs in the last 24 hours by status.', array_map(fn ($st, $n) => [['status' => $st], $n], array_keys($s['reports']['runs_24h']), $s['reports']['runs_24h']));
        $metric('opexos_report_duration_seconds_24h', 'gauge', 'Report generation time, last 24 hours.', array_values(array_filter([
            isset($s['reports']['duration_seconds_24h']['p50']) ? [['quantile' => '0.5'], (float) $s['reports']['duration_seconds_24h']['p50']] : null,
            isset($s['reports']['duration_seconds_24h']['p95']) ? [['quantile' => '0.95'], (float) $s['reports']['duration_seconds_24h']['p95']] : null,
        ])));
        $metric('opexos_workspace_deletions_pending', 'gauge', 'Workspaces waiting for the purge.', [[[], $s['retention_and_deletion']['deletions_pending']]]);

        return new Response(implode("\n", $out)."\n", 200, ['Content-Type' => 'text/plain; version=0.0.4; charset=utf-8']);
    }
}
