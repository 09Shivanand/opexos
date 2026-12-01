<?php

namespace App\Support\Queue;

use App\Support\Tenancy\TenantContext;

/**
 * Captures the current tenant at dispatch time and re-binds it when the job runs.
 */
trait CarriesTenant
{
    public string $tenantId = '';

    protected function captureTenant(): void
    {
        $this->tenantId = app(TenantContext::class)->requireId();
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [new TenantAware];
    }
}
