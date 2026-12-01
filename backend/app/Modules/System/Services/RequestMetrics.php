<?php

namespace App\Modules\System\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Request counters and latency histograms kept in the shared cache, so every PHP worker adds
 * to the same series. Dimensions are a fixed set (route group × status class), so every series
 * is known in advance and the scrape never needs to list keys. No tenant or user labels.
 */
final class RequestMetrics
{
    public const GROUPS = ['capture', 'analysis', 'reports', 'ai', 'auth', 'read', 'write', 'health'];

    public const STATUSES = ['2xx', '3xx', '4xx', '5xx'];

    /** Upper bounds in seconds (Prometheus "le"). */
    public const BUCKETS = [0.05, 0.1, 0.25, 0.5, 1, 2.5, 5, 10];

    private const PREFIX = 'metrics:http:';

    public static function group(Request $request): string
    {
        $uri = $request->route()?->uri() ?? $request->path();

        return match (true) {
            str_starts_with($uri, 'health') => 'health',
            str_starts_with($uri, 'api/v1/auth/') => 'auth',
            str_contains($uri, '/observations') && $request->isMethod('POST') => 'capture',
            str_contains($uri, '/analysis') || str_ends_with($uri, '/kpis') => 'analysis',
            str_contains($uri, 'report') || str_contains($uri, 'exports') => 'reports',
            str_contains($uri, '/ai') || str_starts_with($uri, 'api/v1/ai') => 'ai',
            $request->isMethod('GET') || $request->isMethod('HEAD') => 'read',
            default => 'write',
        };
    }

    public function record(string $group, int $status, float $seconds): void
    {
        $class = intdiv(max(200, min(599, $status)), 100).'xx';
        $bucket = '+Inf';
        foreach (self::BUCKETS as $le) {
            if ($seconds <= $le) {
                $bucket = (string) $le;
                break;
            }
        }
        $base = self::PREFIX."{$group}:{$class}:";
        try {
            self::inc($base.'count', 1);
            self::inc($base.'sum_ms', (int) round($seconds * 1000));
            self::inc($base.'bucket:'.$bucket, 1);
        } catch (Throwable) {
            // Metrics never break a request.
        }
    }

    /**
     * @return list<array{group: string, status: string, count: int, sum: float, buckets: array<string, int>}>
     *         buckets are cumulative, as Prometheus expects
     */
    public function snapshot(): array
    {
        $out = [];
        foreach (self::GROUPS as $g) {
            foreach (self::STATUSES as $s) {
                $base = self::PREFIX."{$g}:{$s}:";
                $count = (int) Cache::get($base.'count', 0);
                if ($count === 0) {
                    continue;
                }
                $cumulative = 0;
                $buckets = [];
                foreach ([...array_map('strval', self::BUCKETS), '+Inf'] as $le) {
                    $cumulative += (int) Cache::get($base.'bucket:'.$le, 0);
                    $buckets[$le] = $cumulative;
                }
                $buckets['+Inf'] = max($buckets['+Inf'], $count);
                $out[] = ['group' => $g, 'status' => $s, 'count' => $count, 'sum' => ((int) Cache::get($base.'sum_ms', 0)) / 1000, 'buckets' => $buckets];
            }
        }

        return $out;
    }

    private static function inc(string $key, int $by): void
    {
        // Some cache stores cannot increment a missing key.
        if (Cache::increment($key, $by) === false && ! Cache::add($key, $by)) {
            Cache::increment($key, $by);
        }
    }
}
