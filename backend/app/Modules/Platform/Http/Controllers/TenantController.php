<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Identity\Http\Resources\UserResource;
use App\Modules\Platform\Actions\ProvisionTenant;
use App\Modules\Platform\Http\Requests\ProvisionTenantRequest;
use App\Modules\Tenancy\Http\Resources\TenantResource;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Http\ApiResponse;
use App\Support\Http\ListQuery;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Platform administration: workspace lifecycle only, never workspace business data. */
final class TenantController
{
    public function index(Request $request): JsonResponse
    {
        // Workspaces waiting for deletion stay visible here (they are soft-deleted elsewhere).
        $query = Tenant::withTrashed();
        ListQuery::search($query, $request, ['name', 'slug']);
        ListQuery::sort($query, $request, ['name' => 'name', 'slug' => 'slug', 'created_at' => 'created_at'], 'name');

        return ApiResponse::paginated(ListQuery::paginate($query, $request), TenantResource::class);
    }

    public function store(ProvisionTenantRequest $request, ProvisionTenant $provision): JsonResponse
    {
        $data = $request->validated();
        $result = $provision->handle(collect($data)->except('admin')->all(), $data['admin'], $request->user());

        $tenant = $result['tenant'];
        $admin = app(TenantContext::class)->runAs($tenant, fn () => (new UserResource($result['admin']))->resolve($request));

        return ApiResponse::created([
            'tenant' => (new TenantResource($tenant))->resolve($request),
            'admin' => $admin,
        ], 'Workspace provisioned.');
    }

    public function update(Request $request, Tenant $tenant, AuditLogger $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:160'],
            'status' => ['sometimes', Rule::in(['active', 'suspended'])],
            'entitlements' => ['sometimes', 'array:white_label,ai'],
            'entitlements.white_label' => ['sometimes', 'boolean'],
            'entitlements.ai' => ['sometimes', 'boolean'],
        ]);
        // Plan entitlements live in the workspace settings; only the platform can change them.
        if (isset($data['entitlements'])) {
            $settings = $tenant->settings ?? [];
            $settings['entitlements'] = array_merge($settings['entitlements'] ?? [], $data['entitlements']);
            $data['settings'] = $settings;
            unset($data['entitlements']);
        }

        DB::transaction(function () use ($tenant, $data, $audit, $request, $context) {
            $old = $tenant->only(array_keys($data));
            $tenant->fill($data)->save();
            if ($tenant->wasChanged('status') && $tenant->status === Tenant::STATUS_SUSPENDED) {
                // Revoke every session of the workspace immediately.
                DB::table('personal_access_tokens')->where('tenant_id', $tenant->id)->delete();
            }
            $audit->record('platform.tenant_updated', null, $old, $tenant->only(array_keys($data)), ['tenant_id' => $tenant->id, 'slug' => $tenant->slug], $request->user());
            $context->runAs($tenant, fn () => $audit->record('tenant.updated_by_platform', null, $old, $tenant->only(array_keys($data))));
        });

        return ApiResponse::ok(new TenantResource($tenant), 'Workspace updated.');
    }
}
