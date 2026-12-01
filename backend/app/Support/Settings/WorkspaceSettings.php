<?php

namespace App\Support\Settings;

use App\Modules\Tenancy\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Arr;

/**
 * Typed access to a workspace's settings (tenants.settings jsonb) with platform defaults.
 * Sections: security, ai, reports, operators, retention.
 */
final class WorkspaceSettings
{
    public const AI_DEFAULTS = [
        'enabled' => false,
        'capabilities' => ['classification', 'patterns', 'findings', 'recommendations', 'report_drafting'],
        'monthly_token_budget' => 500000,
    ];

    public const REPORT_DEFAULTS = [
        'paper_size' => 'a4',
        'confidentiality_label' => 'Confidential',
        'white_label' => false,
    ];

    public function __construct(private readonly TenantContext $context) {}

    public function tenant(): Tenant
    {
        return $this->context->tenant() ?? throw new \App\Support\Exceptions\MissingTenantContext;
    }

    /** @return array<string, mixed> */
    public function security(?Tenant $tenant = null): array
    {
        $tenant ??= $this->tenant();

        return array_merge(config('opexos.security_defaults'), Arr::get($tenant->settings ?? [], 'security', []));
    }

    /** @return array<string, mixed> */
    public function ai(?Tenant $tenant = null): array
    {
        $tenant ??= $this->tenant();

        return array_merge(self::AI_DEFAULTS, Arr::get($tenant->settings ?? [], 'ai', []));
    }

    /** @return array<string, mixed> */
    public function reports(?Tenant $tenant = null): array
    {
        $tenant ??= $this->tenant();

        return array_merge(self::REPORT_DEFAULTS, Arr::get($tenant->settings ?? [], 'reports', []));
    }

    /** @return array<string, int|null> */
    public function retention(?Tenant $tenant = null): array
    {
        $tenant ??= $this->tenant();

        return array_merge(config('opexos.retention.defaults'), Arr::get($tenant->settings ?? [], 'retention', []));
    }

    public function tokenTtlMinutes(?Tenant $tenant): int
    {
        if ($tenant === null) {
            return (int) config('opexos.auth.token_ttl_minutes');
        }

        return min((int) $this->security($tenant)['token_ttl_minutes'], (int) config('opexos.auth.max_token_ttl_minutes'));
    }

    public function passwordMinLength(?Tenant $tenant = null): int
    {
        $tenant ??= $this->context->tenant();
        $min = (int) config('opexos.auth.password_min_length');

        return $tenant ? max($min, (int) $this->security($tenant)['password_min_length']) : $min;
    }

    /** @param array<string, mixed> $values */
    public function update(string $section, array $values): Tenant
    {
        $tenant = $this->tenant();
        $settings = $tenant->settings ?? [];
        $settings[$section] = array_merge($settings[$section] ?? [], $values);
        $tenant->settings = $settings;
        $tenant->save();

        return $tenant;
    }
}
