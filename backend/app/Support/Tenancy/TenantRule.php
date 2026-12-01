<?php

namespace App\Support\Tenancy;

use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Rules\Unique;
use Illuminate\Validation\Rule;

/**
 * Validation rules that are explicitly tenant-scoped (RLS also applies underneath).
 */
final class TenantRule
{
    public static function exists(string $table, string $column = 'id'): Exists
    {
        return Rule::exists($table, $column)
            ->where('tenant_id', app(TenantContext::class)->requireId())
            ->when(in_array($table, ['organizations', 'org_units', 'users', 'equipment', 'teams', 'shifts', 'operators', 'batches', 'projects', 'studies', 'process_nodes'], true), fn (Exists $rule) => $rule->whereNull('deleted_at'));
    }

    /** Exists in this tenant AND belongs to the given organization (blocks cross-customer links). */
    public static function inOrganization(string $table, ?string $organizationId, string $column = 'id'): Exists
    {
        return self::exists($table, $column)->where('organization_id', $organizationId ?? '00000000-0000-0000-0000-000000000000');
    }

    public static function unique(string $table, string $column): Unique
    {
        return Rule::unique($table, $column)->where('tenant_id', app(TenantContext::class)->requireId());
    }
}
