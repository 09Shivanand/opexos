<?php

namespace Tests\Feature\System;

use App\Support\Errors\ErrorTracker;
use App\Support\Exceptions\DomainRuleViolation;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class ErrorTrackingTest extends TestCase
{
    private function probe(\Closure $throw): void
    {
        $this->app['router']->get('/api/v1/_error-probe', $throw)
            ->middleware(['api', \App\Modules\Tenancy\Http\Middleware\BindTenantFromToken::class, 'auth:sanctum']);
    }

    public function test_unhandled_errors_are_sent_with_ids_and_without_personal_data(): void
    {
        config(['opexos.errors.dsn' => 'https://pubkey123@errors.example/42']);
        Http::fake(['errors.example/*' => Http::response(['id' => 'x'])]);
        [$tenant, $admin] = $this->makeTenant('errs');
        $this->probe(fn () => throw new RuntimeException("Import failed for {$admin->email}"));

        $this->actingAsUser($admin)->getJson('/api/v1/_error-probe?secret=1', ['X-Request-Id' => 'req-err-0001'])
            ->assertStatus(500)->assertJsonMissingPath('data.trace');

        Http::assertSent(function (ClientRequest $r) use ($tenant, $admin) {
            $this->assertSame('https://errors.example/api/42/envelope/', $r->url());
            $this->assertStringContainsString('sentry_key=pubkey123', $r->header('X-Sentry-Auth')[0]);
            [$head, $type, $event] = array_map(fn ($l) => json_decode($l, true), explode("\n", trim($r->body())));
            $this->assertSame('event', $type['type']);
            $this->assertSame($head['event_id'], $event['event_id']);
            $this->assertSame($tenant->id, $event['tags']['tenant_id']);
            $this->assertSame('req-err-0001', $event['tags']['request_id']);
            $this->assertSame($admin->id, $event['user']['id']);
            $this->assertSame('opexos@'.config('app.version'), $event['release']);
            $this->assertSame('RuntimeException', $event['exception']['values'][0]['type']);
            $this->assertSame('Import failed for [email]', $event['exception']['values'][0]['value']);
            $this->assertStringNotContainsString($admin->email, $r->body());
            $this->assertStringNotContainsString('secret=1', $r->body(), 'no query string');
            $this->assertStringNotContainsString($admin->name, $r->body());

            return true;
        });
    }

    public function test_database_errors_are_sent_without_their_values(): void
    {
        config(['opexos.errors.dsn' => 'https://k@errors.example/7']);
        Http::fake();
        [$tenant] = $this->makeTenant('dberr');
        $events = $this->inTenant($tenant, function () {
            DB::statement('create temporary table people (email text primary key)');
            DB::insert('insert into people values (?)', ['person@example.com']);
            $out = [];
            foreach ([fn () => DB::insert('insert into people values (?)', ['person@example.com']), fn () => DB::select('select * from people where email = ?::int', ['person@example.com'])] as $fail) {
                try {
                    $fail();
                } catch (\Throwable $e) {
                    $out[] = app(ErrorTracker::class)->event($e);
                }
            }

            return $out;
        });
        $this->assertCount(2, $events);
        $outer = end($events[0]['exception']['values']);
        $this->assertSame('SQLSTATE[23505] insert into people values (?)', $outer['value']);
        foreach ($events as $event) {
            $this->assertStringNotContainsString('person@example.com', json_encode($event), 'no bound value, in any exception of the chain');
        }
    }

    public function test_expected_refusals_and_disabled_tracking_send_nothing(): void
    {
        Http::fake();
        [, $admin] = $this->makeTenant('quiet');
        config(['opexos.errors.dsn' => 'https://k@errors.example/7']);
        $this->probe(fn () => throw new DomainRuleViolation('Study is closed', 'study_closed'));
        $this->actingAsUser($admin)->getJson('/api/v1/_error-probe')->assertStatus(409);

        config(['opexos.errors.dsn' => null]);
        $this->assertNull(app(ErrorTracker::class)->capture(new RuntimeException('x')));
        Http::assertNothingSent();
    }
}
