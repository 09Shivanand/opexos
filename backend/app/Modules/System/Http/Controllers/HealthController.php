<?php

namespace App\Modules\System\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use Throwable;

final class HealthController
{
    /** Liveness: the process is up. Never touches dependencies. */
    public function live(): JsonResponse
    {
        return new JsonResponse(['status' => 'ok', 'service' => 'opexos-api', 'time' => now()->toIso8601String()]);
    }

    /** Readiness: dependencies reachable and safely configured. */
    public function ready(): JsonResponse
    {
        $checks = [
            'database' => $this->check(function () {
                DB::select('select 1');

                return 'ok';
            }),
            'rls_role' => $this->check(function () {
                if (DB::getDriverName() !== 'pgsql') {
                    return 'skipped';
                }
                $role = DB::selectOne('select rolsuper, rolbypassrls from pg_roles where rolname = current_user');
                if ($role->rolsuper || $role->rolbypassrls) {
                    throw new \RuntimeException('Database role bypasses row-level security.');
                }

                return 'ok';
            }, critical: app()->isProduction()),
            'cache' => $this->check(function () {
                $key = 'health:'.Str::random(8);
                Cache::put($key, 'ok', 10);
                $value = Cache::pull($key);

                return $value === 'ok' ? 'ok' : throw new \RuntimeException('Cache round-trip failed.');
            }),
            'redis' => $this->check(function () {
                if (! in_array('redis', [config('cache.default'), config('queue.default')], true)) {
                    return 'skipped';
                }
                Redis::connection()->ping();

                return 'ok';
            }),
        ];

        $ready = collect($checks)->every(fn ($c) => $c['status'] !== 'fail' || ! $c['critical']);

        return new JsonResponse([
            'status' => $ready ? 'ready' : 'not_ready',
            'version' => config('app.version'),
            'checks' => collect($checks)->map(fn ($c) => array_filter(['status' => $c['status'], 'error' => $c['error'] ?? null]))->all(),
        ], $ready ? 200 : 503);
    }

    /** @return array{status: string, critical: bool, error?: string} */
    private function check(callable $probe, bool $critical = true): array
    {
        try {
            return ['status' => $probe(), 'critical' => $critical];
        } catch (Throwable $e) {
            return ['status' => 'fail', 'critical' => $critical, 'error' => config('app.debug') ? $e->getMessage() : 'unavailable'];
        }
    }
}
