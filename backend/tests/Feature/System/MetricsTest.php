<?php

namespace Tests\Feature\System;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MetricsTest extends TestCase
{
    public function test_metrics_are_off_without_a_token_and_refuse_wrong_tokens(): void
    {
        config(['opexos.metrics.token' => '']);
        $this->get('/metrics')->assertNotFound();
        config(['opexos.metrics.token' => 'scrape-secret-123']);
        $this->get('/metrics')->assertUnauthorized();
        $this->get('/metrics', ['Authorization' => 'Bearer wrong'])->assertUnauthorized();
    }

    public function test_prometheus_exposition_with_request_histograms_and_operational_gauges(): void
    {
        config(['opexos.metrics.token' => 'scrape-secret-123']);
        [$tenant, $admin] = $this->makeTenant('zephyr-plant');
        $this->actingAsUser($admin);
        $this->getJson('/api/v1/projects')->assertOk();
        $this->getJson('/api/v1/projects/00000000-0000-0000-0000-000000000000')->assertNotFound();
        $this->getJson('/health')->assertOk();
        DB::table('failed_jobs')->insert(['uuid' => 'f1a2b3c4-0000-4000-8000-000000000001', 'connection' => 'redis', 'queue' => 'reports',
            'payload' => json_encode(['displayName' => 'App\\Modules\\Reporting\\Jobs\\GenerateReport']), 'exception' => "RuntimeException: renderer crashed\n#0 trace", 'failed_at' => now()]);

        $body = $this->get('/metrics', ['Authorization' => 'Bearer scrape-secret-123'])->assertOk()
            ->assertHeader('Content-Type', 'text/plain; version=0.0.4; charset=utf-8')->getContent();

        $this->assertStringContainsString('opexos_build_info{version="'.config('app.version').'",environment="testing"} 1', $body);
        $this->assertMatchesRegularExpression('/^opexos_http_request_duration_seconds_count\{group="read",status="2xx"\} [1-9]/m', $body);
        $this->assertMatchesRegularExpression('/^opexos_http_request_duration_seconds_count\{group="read",status="4xx"\} 1$/m', $body);
        $this->assertMatchesRegularExpression('/^opexos_http_request_duration_seconds_bucket\{group="health",status="2xx",le="\+Inf"\} 1$/m', $body);
        $this->assertStringContainsString('opexos_failed_jobs{window="all"} 1', $body);
        $this->assertStringContainsString('opexos_queue_depth{queue="reports"}', $body);
        $this->assertStringContainsString('opexos_workspaces{status="active"} 1', $body);
        $this->assertStringNotContainsString($tenant->slug, $body);
        $this->assertStringNotContainsString($admin->email, $body);

        // Histogram buckets are cumulative.
        preg_match_all('/^opexos_http_request_duration_seconds_bucket\{group="read",status="2xx",le="([^"]+)"\} (\d+)$/m', $body, $m);
        $counts = array_map('intval', $m[2]);
        $sorted = $counts;
        sort($sorted);
        $this->assertSame($sorted, $counts);
    }

    public function test_platform_operations_view_and_failed_job_handling(): void
    {
        $root = $this->makePlatformAdmin();
        DB::table('failed_jobs')->insert(['uuid' => 'f1a2b3c4-0000-4000-8000-000000000002', 'connection' => 'database', 'queue' => 'ai',
            'payload' => json_encode(['displayName' => 'App\\Modules\\Intelligence\\Jobs\\RunAiCapability', 'job' => 'x', 'data' => []]), 'exception' => "RuntimeException: provider down\n#0 trace", 'failed_at' => now()]);
        $this->actingAsUser($root)->getJson('/api/v1/platform/operations')->assertOk()
            ->assertJsonPath('data.failed.0.job', 'RunAiCapability')->assertJsonPath('data.failed.0.error', 'RuntimeException: provider down')
            ->assertJsonPath('data.version', config('app.version'));
        $this->deleteJson('/api/v1/platform/operations/failed-jobs/f1a2b3c4-0000-4000-8000-000000000002')->assertOk();
        $this->assertSame(0, DB::table('failed_jobs')->count());

        [, $admin] = $this->makeTenant('notplatform');
        $this->actingAsUser($admin)->getJson('/api/v1/platform/operations')->assertForbidden();
    }
}
