<?php

namespace Tests\Unit;

use App\Modules\Tenancy\Http\Middleware\ResolveRequestedTenant;
use Illuminate\Http\Request;
use Tests\TestCase;

class RequestedTenantTest extends TestCase
{
    public function test_header_wins_and_is_normalised(): void
    {
        $request = Request::create('http://other.opexos.test/api');
        $request->headers->set('X-Tenant', ' ACME ');

        $this->assertSame('acme', ResolveRequestedTenant::slugFrom($request));
    }

    public function test_subdomain_of_the_configured_base_domain(): void
    {
        config(['opexos.tenancy.base_domain' => 'opexos.test']);

        $this->assertSame('acme', ResolveRequestedTenant::slugFrom(Request::create('https://acme.opexos.test/x')));
        $this->assertNull(ResolveRequestedTenant::slugFrom(Request::create('https://opexos.test/x')));
        $this->assertNull(ResolveRequestedTenant::slugFrom(Request::create('https://app.opexos.test/x')), 'reserved');
        $this->assertNull(ResolveRequestedTenant::slugFrom(Request::create('https://a.b.opexos.test/x')), 'nested');
        $this->assertNull(ResolveRequestedTenant::slugFrom(Request::create('https://acme.evil-opexos.test/x')));
    }

    public function test_no_base_domain_means_header_only(): void
    {
        config(['opexos.tenancy.base_domain' => '']);

        $this->assertNull(ResolveRequestedTenant::slugFrom(Request::create('https://acme.opexos.test/x')));
    }
}
