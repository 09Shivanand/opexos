<?php

namespace App\Modules\Intelligence\Context;

use App\Modules\Configuration\Models\TemplateApplication;
use App\Modules\Configuration\Models\TemplateVersion;
use App\Modules\Configuration\Services\Vocabulary;

/** Terminology and the industry template's AI notes for the customer being analysed. */
final class DomainContext
{
    public function __construct(private readonly Vocabulary $vocabulary) {}

    /** @return array<string, mixed> */
    public function for(string $organizationId): array
    {
        $application = TemplateApplication::query()->where(fn ($q) => $q->where('organization_id', $organizationId)->orWhereNull('organization_id'))
            ->orderByRaw('organization_id IS NULL')->latest('applied_at')->first();
        $definition = $application ? TemplateVersion::query()->find($application->template_version_id)?->definition : null;
        $terms = [];
        foreach (['study', 'element', 'cycle', 'batch', 'operator', 'shift', 'finding', 'recommendation', 'action'] as $k) {
            $terms[$k] = $this->vocabulary->singular($k);
        }

        return [
            'industry_template' => $definition['name'] ?? null,
            'regulated' => (bool) ($definition['regulated'] ?? false),
            'notes' => $definition['ai_context']['domain_notes'] ?? null,
            'glossary' => $definition['ai_context']['glossary'] ?? [],
            'terminology' => $terms,
        ];
    }
}
