<?php

namespace App\Modules\Reporting\Support;

use App\Modules\Files\Models\StoredFile;
use App\Modules\Files\Services\TenantStorage;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Settings\WorkspaceSettings;

/**
 * Report and e-mail branding of a workspace (tenants.branding) plus report settings
 * (tenants.settings.reports). White-labelling hides OpExOS attribution, and only when the
 * platform granted it to the workspace.
 */
final class Branding
{
    public const DEFAULTS = [
        'company_name' => null,
        'primary_color' => '#1F4E79',
        'header_text' => null,
        'footer_text' => null,
        'logo_file_id' => null,
    ];

    public function __construct(private readonly WorkspaceSettings $settings, private readonly TenantStorage $storage) {}

    /** @return array<string, mixed> */
    public function for(Tenant $tenant): array
    {
        $b = array_merge(self::DEFAULTS, array_intersect_key($tenant->branding ?? [], self::DEFAULTS));
        $r = $this->settings->reports($tenant);
        $allowed = self::whiteLabelAllowed($tenant);

        return array_merge($b, [
            'company_name' => $b['company_name'] ?: $tenant->name,
            'paper_size' => $r['paper_size'],
            'confidentiality_label' => $r['confidentiality_label'],
            'white_label' => $allowed && (bool) $r['white_label'],
            'white_label_allowed' => $allowed,
        ]);
    }

    public static function whiteLabelAllowed(Tenant $tenant): bool
    {
        return (bool) (($tenant->settings ?? [])['entitlements']['white_label'] ?? false);
    }

    /** The logo as a data URI for embedding in a PDF (never fetched over the network). */
    public function logoDataUri(array $branding): ?string
    {
        if (! $branding['logo_file_id']) {
            return null;
        }
        $file = StoredFile::query()->find($branding['logo_file_id']);
        if (! $file) {
            return null;
        }

        return 'data:'.$file->mime_type.';base64,'.base64_encode($this->storage->contents($file));
    }

    /** WCAG contrast ratio of white text on the colour. */
    public static function contrastWithWhite(string $hex): float
    {
        $hex = ltrim($hex, '#');
        $rgb = array_map(fn ($c) => hexdec($c) / 255, str_split($hex, 2));
        $lin = array_map(fn ($c) => $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4, $rgb);
        $l = 0.2126 * $lin[0] + 0.7152 * $lin[1] + 0.0722 * $lin[2];

        return 1.05 / ($l + 0.05);
    }
}
