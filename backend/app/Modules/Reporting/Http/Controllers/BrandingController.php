<?php

namespace App\Modules\Reporting\Http\Controllers;

use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Files\Models\StoredFile;
use App\Modules\Files\Services\TenantStorage;
use App\Modules\Reporting\Support\Branding;
use App\Support\Exceptions\DomainRuleViolation;
use App\Support\Http\ApiResponse;
use App\Support\Settings\WorkspaceSettings;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class BrandingController
{
    public function __construct(private readonly Branding $branding, private readonly TenantContext $tenant, private readonly WorkspaceSettings $settings, private readonly AuditLogger $audit) {}

    public function show(Request $request): JsonResponse
    {
        return ApiResponse::ok($this->payload());
    }

    public function update(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission('branding.manage'), 403);
        $tenant = $this->tenant->tenant();
        $data = $request->validate([
            'company_name' => ['sometimes', 'nullable', 'string', 'max:160'],
            'primary_color' => ['sometimes', 'string', 'regex:/^#[0-9a-fA-F]{6}$/', self::contrast()],
            'header_text' => ['sometimes', 'nullable', 'string', 'max:160'],
            'footer_text' => ['sometimes', 'nullable', 'string', 'max:200'],
            'paper_size' => ['sometimes', 'in:a4,letter'],
            'confidentiality_label' => ['sometimes', 'nullable', 'string', 'max:80'],
            'white_label' => ['sometimes', 'boolean'],
        ]);
        if (! empty($data['white_label']) && ! Branding::whiteLabelAllowed($tenant)) {
            throw new DomainRuleViolation('White-labelling is not included in this workspace\'s plan.', 'white_label_not_allowed');
        }
        $old = $this->payload();
        $brand = array_intersect_key($data, Branding::DEFAULTS);
        if ($brand) {
            $tenant->branding = array_merge($tenant->branding ?? [], $brand);
            $tenant->save();
        }
        $reports = array_intersect_key($data, WorkspaceSettings::REPORT_DEFAULTS);
        if ($reports) {
            $this->settings->update('reports', $reports);
        }
        $this->audit->record('workspace.branding_updated', null, array_intersect_key($old, $data), $data);

        return ApiResponse::ok($this->payload(), 'Branding saved.');
    }

    public function logo(Request $request, TenantStorage $storage): JsonResponse
    {
        abort_unless($request->user()->hasPermission('branding.manage'), 403);
        $request->validate(['file' => ['required', 'file', 'max:2048']]);
        $tenant = $this->tenant->tenant();
        $previous = ($id = $tenant->branding['logo_file_id'] ?? null) ? StoredFile::query()->find($id) : null;
        $file = $storage->store($request->file('file'), 'branding', $previous);
        $tenant->branding = array_merge($tenant->branding ?? [], ['logo_file_id' => $file->id]);
        $tenant->save();
        $this->audit->record('workspace.logo_uploaded', $file);

        return ApiResponse::ok($this->payload(), 'Logo uploaded.');
    }

    public function removeLogo(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission('branding.manage'), 403);
        $tenant = $this->tenant->tenant();
        $tenant->branding = array_merge($tenant->branding ?? [], ['logo_file_id' => null]);
        $tenant->save();
        $this->audit->record('workspace.logo_removed');

        return ApiResponse::ok($this->payload(), 'Logo removed.');
    }

    /**
     * The logo as a data URI: small (≤ 2 MB), works under the SPA's CSP (img-src 'self' data:)
     * and needs no cross-origin request to object storage.
     */
    public function logoUrl(Request $request): JsonResponse
    {
        return ApiResponse::ok(['url' => $this->branding->logoDataUri($this->branding->for($this->tenant->tenant()))]);
    }

    /** @return array<string, mixed> */
    private function payload(): array
    {
        $b = $this->branding->for($this->tenant->tenant());

        return $b + ['has_logo' => $b['logo_file_id'] !== null, 'contrast_ratio' => round(Branding::contrastWithWhite($b['primary_color']), 2)];
    }

    /** White header text must stay readable on the brand colour (WCAG AA, 4.5:1). */
    private static function contrast(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            if (is_string($value) && preg_match('/^#[0-9a-fA-F]{6}$/', $value) && Branding::contrastWithWhite($value) < 4.5) {
                $fail(sprintf('White text on this colour has a contrast of %.1f:1; choose a darker colour (at least 4.5:1).', Branding::contrastWithWhite($value)));
            }
        };
    }
}
