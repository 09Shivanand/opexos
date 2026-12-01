<?php

namespace Tests\Feature\Security;

use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    public function test_every_response_carries_the_baseline_headers(): void
    {
        foreach (['/health', '/api/v1/no-such-endpoint', '/api/v1/studies'] as $path) {
            $r = $this->getJson($path);
            $r->assertHeader('X-Content-Type-Options', 'nosniff')
                ->assertHeader('X-Frame-Options', 'DENY')
                ->assertHeader('Referrer-Policy', 'no-referrer')
                ->assertHeader('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'");
            $this->assertStringContainsString('no-store', (string) $r->headers->get('Cache-Control'), $path);
        }
    }
}
