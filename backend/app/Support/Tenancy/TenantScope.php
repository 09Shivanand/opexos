<?php

namespace App\Support\Tenancy;

use App\Support\Exceptions\MissingTenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Application-level tenant filter. PostgreSQL RLS enforces the same rule underneath;
 * this scope keeps queries correct on every driver and produces readable SQL.
 */
final class TenantScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $context = app(TenantContext::class);
        $column = $model->qualifyColumn('tenant_id');

        if ($context->isBypassing()) {
            return;
        }

        if ($context->hasTenant()) {
            $builder->where($column, $context->id());

            return;
        }

        if ($context->isPlatform() && method_exists($model, 'allowsPlatformRows') && $model->allowsPlatformRows()) {
            $builder->whereNull($column);

            return;
        }

        throw new MissingTenantContext;
    }
}
