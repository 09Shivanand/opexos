<?php

namespace Tests\Feature\System;

use Tests\TestCase;

class HealthTest extends TestCase
{
    public function test_liveness(): void
    {
        $this->getJson('/health')->assertOk()->assertJsonPath('status', 'ok')->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_readiness_checks_dependencies(): void
    {
        $this->getJson('/health/ready')->assertOk()
            ->assertJsonPath('status', 'ready')
            ->assertJsonPath('checks.database.status', 'ok')
            ->assertJsonPath('checks.rls_role.status', 'ok')
            ->assertJsonPath('checks.cache.status', 'ok');
    }

    public function test_unknown_api_routes_use_the_error_envelope(): void
    {
        $this->getJson('/api/v1/does-not-exist')->assertNotFound()
            ->assertJsonStructure(['data', 'message', 'error' => ['code', 'status', 'details', 'request_id']])
            ->assertJsonPath('error.code', 'not_found');
    }

    public function test_api_responses_carry_security_headers(): void
    {
        $this->getJson('/api/v1/auth/me')->assertStatus(401)
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Cache-Control', 'no-store, private');
    }
}
