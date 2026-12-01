<?php

namespace App\Support\Tenancy;

use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Marks a model as tenant-owned:
 *  - every query is filtered to the bound tenant (fails closed without one);
 *  - tenant_id is always taken from the context on create - a tenant_id supplied by a
 *    client is ignored, so it can never be forged.
 *
 * Trusted platform code may create rows for an explicit tenant only inside
 * TenantContext::runAs($tenant, ...).
 */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope);

        static::creating(function ($model): void {
            $context = app(TenantContext::class);

            if ($context->hasTenant()) {
                $model->tenant_id = $context->id();

                return;
            }

            if ($context->isBypassing() && $model->tenant_id !== null) {
                return;
            }

            if (method_exists($model, 'allowsPlatformRows') && $model->allowsPlatformRows()
                && ($context->isPlatform() || $context->isBypassing())) {
                $model->tenant_id = null;

                return;
            }

            $context->requireId();
        });

        static::updating(function ($model): void {
            if ($model->isDirty('tenant_id')) {
                throw new \LogicException('tenant_id is immutable.');
            }
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
