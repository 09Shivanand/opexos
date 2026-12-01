<?php

namespace Tests\Feature\System;

use App\Support\Logging\ContextProcessor;
use Illuminate\Support\Facades\Log;
use Monolog\Handler\TestHandler;
use Tests\TestCase;

class LoggingTest extends TestCase
{
    public function test_log_lines_carry_request_tenant_and_user_ids_and_no_secrets(): void
    {
        [$tenant, $admin] = $this->makeTenant('logs');
        $handler = new TestHandler;
        $logger = Log::channel('single')->getLogger();
        $logger->pushHandler($handler);

        $this->actingAsUser($admin);
        $this->app['router']->get('/api/v1/_log-probe', function () {
            Log::channel('single')->warning('probe', ['password' => 'hunter2', 'nested' => ['api_key' => 'k'], 'count' => 3]);

            return response()->json(['ok' => true]);
        })->middleware(['api', \App\Modules\Tenancy\Http\Middleware\BindTenantFromToken::class, 'auth:sanctum']);
        $rid = $this->getJson('/api/v1/_log-probe', ['X-Request-Id' => 'req-12345678'])->assertOk()->headers->get('X-Request-Id');

        $record = collect($handler->getRecords())->firstWhere('message', 'probe');
        $this->assertNotNull($record);
        $this->assertSame('req-12345678', $rid);
        $this->assertSame('req-12345678', $record->extra['request_id'] ?? $record->context['request_id'] ?? null);
        $this->assertSame($tenant->id, $record->extra['tenant_id']);
        $this->assertSame($admin->id, $record->extra['user_id']);
        $this->assertSame('[redacted]', $record->context['password']);
        $this->assertSame('[redacted]', $record->context['nested']['api_key']);
        $this->assertSame(3, $record->context['count']);
        $this->assertSame(config('app.version'), $record->extra['release']);
    }

    public function test_logged_database_errors_never_include_bound_values(): void
    {
        $handler = new TestHandler;
        Log::channel('single')->getLogger()->pushHandler($handler);
        try {
            \Illuminate\Support\Facades\DB::select('select * from users where email = ?::int', ['person@example.com']);
        } catch (\Throwable $e) {
            report($e);
        }
        $record = collect($handler->getRecords())->last();
        $this->assertMatchesRegularExpression('/^SQLSTATE\[\w+\] select \* from users where email = \?::int$/', $record->message);
        $this->assertStringNotContainsString('person@example.com', json_encode([$record->message, $record->context]));
    }

    public function test_redaction_is_recursive_and_key_based(): void
    {
        $out = ContextProcessor::redact(['Authorization' => 'Bearer x', 'user' => ['password_confirmation' => 'p', 'name_code' => 'OP-1'], 'dsn' => 'https://k@s/1']);
        $this->assertSame(['Authorization' => '[redacted]', 'user' => ['password_confirmation' => '[redacted]', 'name_code' => 'OP-1'], 'dsn' => '[redacted]'], $out);
    }
}
