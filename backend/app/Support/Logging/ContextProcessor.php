<?php

namespace App\Support\Logging;

use App\Support\Errors\ErrorTracker;
use App\Support\Tenancy\TenantContext;
use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;
use Throwable;

/**
 * Adds who and where to every log record — tenant id, user id, release — and removes secrets
 * from the context. Ids only: names and e-mail addresses never go to logs.
 *
 * Reads only what is already resolved, so logging never triggers a database query.
 */
final class ContextProcessor implements ProcessorInterface
{
    private const SECRET_KEYS = '/pass(word)?|secret|token|authorization|api[_-]?key|cookie|dsn|credential/i';

    public function __invoke(LogRecord $record): LogRecord
    {
        $extra = $record->extra;
        $app = app();
        if ($app->resolved(TenantContext::class)) {
            $ctx = $app->make(TenantContext::class);
            $extra['tenant_id'] = $ctx->id();
            if ($ctx->isPlatform()) {
                $extra['scope'] = 'platform';
            }
        }
        if ($app->resolved('auth') && $app['auth']->hasResolvedGuards() && $app['auth']->guard()->hasUser()) {
            $extra['user_id'] = $app['auth']->guard()->id();
        }
        $extra['release'] = config('app.version');

        $context = self::redact($record->context);
        $message = $record->message;
        if (($e = $record->context['exception'] ?? null) instanceof Throwable) {
            // Database errors embed bound values in their message; log the safe form only.
            $safe = ErrorTracker::message($e);
            $context['exception'] = ['class' => $e::class, 'message' => $safe, 'code' => $e->getCode(),
                'file' => $e->getFile().':'.$e->getLine(), 'trace' => array_slice(explode("\n", $e->getTraceAsString()), 0, 30)];
            if ($message === $e->getMessage()) {
                $message = $safe;
            }
        }

        return $record->with(message: $message, context: $context, extra: array_filter($extra, fn ($v) => $v !== null));
    }

    /** @param array<mixed> $data @return array<mixed> */
    public static function redact(array $data): array
    {
        foreach ($data as $k => $v) {
            if (is_string($k) && preg_match(self::SECRET_KEYS, $k)) {
                $data[$k] = '[redacted]';
            } elseif (is_array($v)) {
                $data[$k] = self::redact($v);
            }
        }

        return $data;
    }
}
