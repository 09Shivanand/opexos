<?php

namespace App\Support\Errors;

use App\Support\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Sends unhandled errors to Sentry (or any service that accepts Sentry envelopes, e.g.
 * GlitchTip) when ERROR_TRACKING_DSN is set. Dependency-free: one HTTP POST per error.
 *
 * Privacy: tags carry ids only (tenant, user, request); no request body, headers, query
 * string, names or e-mail addresses. Database errors are sent as SQLSTATE + parameterised SQL,
 * never with their bound values. Sending never throws and never blocks for more than 2 s.
 */
final class ErrorTracker
{
    /** @var list<array<string, mixed>> */
    private array $pending = [];

    private bool $flushRegistered = false;

    public function enabled(): bool
    {
        return (bool) $this->dsn();
    }

    public function capture(Throwable $e): ?string
    {
        $dsn = $this->dsn();
        if (! $dsn || mt_rand() / mt_getrandmax() > (float) config('opexos.errors.sample_rate', 1.0)) {
            return null;
        }
        $event = $this->event($e);
        if (app()->runningInConsole() || ! app()->bound('request')) {
            $this->send($dsn, $event);
        } else {
            // After the response: the user never waits for the error service.
            $this->pending[] = $event;
            if (! $this->flushRegistered) {
                $this->flushRegistered = true;
                app()->terminating(fn () => $this->flush());
            }
        }

        return $event['event_id'];
    }

    public function flush(): void
    {
        $dsn = $this->dsn();
        foreach ($dsn ? $this->pending : [] as $event) {
            $this->send($dsn, $event);
        }
        $this->pending = [];
    }

    /** @return array<string, mixed> */
    public function event(Throwable $e): array
    {
        $exceptions = [];
        for ($x = $e, $depth = 0; $x && $depth < 5; $x = $x->getPrevious(), $depth++) {
            array_unshift($exceptions, [
                'type' => $x::class,
                'value' => self::message($x),
                'stacktrace' => ['frames' => self::frames($x)],
            ]);
        }
        $ctx = app()->resolved(TenantContext::class) ? app(TenantContext::class) : null;
        $request = app()->bound('request') && ! app()->runningInConsole() ? request() : null;
        $user = app()->resolved('auth') && app('auth')->hasResolvedGuards() && app('auth')->guard()->hasUser() ? app('auth')->guard()->id() : null;

        return array_filter([
            'event_id' => str_replace('-', '', (string) Str::uuid()),
            'timestamp' => now()->toIso8601String(),
            'platform' => 'php',
            'level' => 'error',
            'logger' => 'opexos',
            'release' => 'opexos@'.config('app.version'),
            'environment' => config('app.env'),
            'server_name' => config('opexos.errors.server_name') ?: gethostname(),
            'exception' => ['values' => $exceptions],
            'tags' => array_filter([
                'tenant_id' => $ctx?->id(),
                'request_id' => Context::get('request_id'),
                'route' => $request?->route()?->uri(),
                'queue_job' => Context::get('job'),
            ]),
            'user' => $user ? ['id' => (string) $user] : null,
            'request' => $request ? ['method' => $request->method(), 'url' => $request->url()] : null,
        ]);
    }

    /** Exception text safe for logs and error tracking: no bound values, no e-mail addresses. */
    public static function message(Throwable $e): string
    {
        if ($e instanceof QueryException) {
            return 'SQLSTATE['.($e->errorInfo[0] ?? $e->getCode()).'] '.$e->getSql();
        }
        if ($e instanceof \PDOException) {
            // The driver's text can quote values ("Key (email)=(…)", "invalid input … \"abc\""):
            // keep the first line with every quoted or keyed value removed.
            $first = strtok($e->getMessage(), "\n") ?: '';

            return (string) preg_replace(['/\([^)]*\)=\([^)]*\)/', '/"[^"]*"/', "/'[^']*'/"], ['(…)=(…)', '"…"', "'…'"], $first);
        }
        $m = preg_replace('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', '[email]', $e->getMessage()) ?? '';

        return mb_strimwidth($m, 0, 1000, '…');
    }

    /** @return list<array<string, mixed>> oldest call first, as Sentry expects */
    private static function frames(Throwable $e): array
    {
        $base = base_path().'/';
        $frames = [['filename' => str_replace($base, '', $e->getFile()), 'lineno' => $e->getLine(), 'in_app' => ! str_contains($e->getFile(), '/vendor/')]];
        foreach (array_slice($e->getTrace(), 0, 50) as $f) {
            $file = $f['file'] ?? '[internal]';
            $frames[] = ['filename' => str_replace($base, '', $file), 'lineno' => $f['line'] ?? 0,
                'function' => isset($f['class']) ? $f['class'].($f['type'] ?? '::').$f['function'] : ($f['function'] ?? null),
                'in_app' => ! str_contains($file, '/vendor/')];
        }

        return array_reverse($frames);
    }

    /** @return array{endpoint: string, key: string}|null */
    private function dsn(): ?array
    {
        $dsn = (string) config('opexos.errors.dsn');
        if ($dsn === '' || ! ($p = parse_url($dsn)) || empty($p['user']) || empty($p['host']) || empty($p['path'])) {
            return null;
        }
        $project = trim(basename($p['path']), '/');
        $prefix = rtrim(dirname($p['path']), '/');
        $port = isset($p['port']) ? ':'.$p['port'] : '';

        return ['endpoint' => "{$p['scheme']}://{$p['host']}{$port}{$prefix}/api/{$project}/envelope/", 'key' => $p['user']];
    }

    /** @param array{endpoint: string, key: string} $dsn @param array<string, mixed> $event */
    private function send(array $dsn, array $event): void
    {
        $body = json_encode(['event_id' => $event['event_id'], 'sent_at' => now()->toIso8601String()])."\n"
            .json_encode(['type' => 'event'])."\n"
            .json_encode($event, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)."\n";
        try {
            Http::timeout(2)->connectTimeout(1)
                ->withHeaders([
                    'Content-Type' => 'application/x-sentry-envelope',
                    'X-Sentry-Auth' => 'Sentry sentry_version=7, sentry_client=opexos/'.config('app.version').', sentry_key='.$dsn['key'],
                ])
                ->withBody($body, 'application/x-sentry-envelope')
                ->post($dsn['endpoint']);
        } catch (Throwable) {
            // Error tracking must never cause an error.
        }
    }
}
