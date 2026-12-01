<?php

namespace App\Modules\Reporting\Services;

use App\Modules\Analysis\Services\AnalysisCache;
use App\Modules\Configuration\Services\Vocabulary;
use App\Modules\Engagement\Models\Project;
use App\Modules\Engagement\Models\Study;
use App\Modules\Kpi\Services\KpiService;
use App\Modules\Organization\Models\Organization;
use App\Modules\Reporting\Document\ReportContext;
use App\Modules\Reporting\Models\ReportRun;
use App\Modules\Reporting\Models\ReportTemplate;
use App\Modules\Reporting\Renderers\CsvRenderer;
use App\Modules\Reporting\Renderers\PdfRenderer;
use App\Modules\Reporting\Renderers\XlsxRenderer;
use App\Modules\Reporting\Sections\SectionRegistry;
use App\Modules\Reporting\Support\Branding;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/** Template + scope → format-independent document → bytes in the requested format. */
final class ReportBuilder
{
    public function __construct(
        private readonly AnalysisCache $analysis,
        private readonly KpiService $kpis,
        private readonly Vocabulary $vocabulary,
        private readonly Branding $branding,
        private readonly TenantContext $tenant,
    ) {}

    /** @return array<string, mixed> */
    public function document(ReportTemplate $template, Study|Project $subject, ?string $requestedBy = null, int $version = 1): array
    {
        $scope = $subject instanceof Study ? 'study' : 'project';
        $branding = $this->branding->for($this->tenant->tenant());
        $context = new ReportContext($scope, $subject, Organization::query()->findOrFail($subject->organization_id), $branding,
            $this->vocabulary, $this->analysis, $this->kpis, CarbonImmutable::now('UTC'), $requestedBy);
        $context->version = $version;

        $sections = [];
        foreach ($template->sections as $entry) {
            $type = is_array($entry) ? $entry['type'] : (string) $entry;
            if ($scope === 'project' && in_array($type, SectionRegistry::STUDY_ONLY, true)) {
                continue;
            }
            if ($built = SectionRegistry::make($type)->build($context)) {
                $sections[] = $built;
            }
        }

        $title = $template->name;
        $subtitle = $subject instanceof Study ? "{$subject->code} · {$subject->name} · {$context->organization->name}" : "{$subject->code} · {$subject->name} · {$context->organization->name}";

        return [
            'title' => $title,
            'subtitle' => $subtitle,
            'branding' => $branding,
            'logo' => null,
            'sections' => $sections,
            'ai_sections' => $context->aiAssistedSections(),
        ];
    }

    /** @return array{bytes: string, name: string, hash: string, ai_sections: list<string>} */
    public function render(ReportRun $run, ReportTemplate $template, Study|Project $subject): array
    {
        $slug = Str::slug(($subject->code ?? '').' '.$template->name) ?: 'report';
        $stamp = now('UTC')->format('Ymd-Hi');

        if ($run->format === 'csv') {
            $ids = $subject instanceof Study ? [$subject->id] : Study::query()->where('project_id', $subject->id)->pluck('id')->all();
            $bytes = app(CsvRenderer::class)->render($ids);

            return ['bytes' => $bytes, 'name' => "{$slug}-observations-{$stamp}.csv", 'hash' => hash('sha256', $bytes), 'ai_sections' => []];
        }

        $version = 1 + ReportRun::query()->where('report_template_id', $template->id)->where('scope_id', $subject->getKey())->where('status', 'done')->where('id', '!=', $run->id)->count();
        $doc = $this->document($template, $subject, $run->requested_by, $version);
        $hash = hash('sha256', json_encode($doc['sections']));
        if ($run->format === 'pdf') {
            $doc['logo'] = $this->branding->logoDataUri($doc['branding']);
            $bytes = app(PdfRenderer::class)->render($doc);
        } else {
            $bytes = app(XlsxRenderer::class)->render($doc);
        }

        return ['bytes' => $bytes, 'name' => "{$slug}-{$stamp}.{$run->format}", 'hash' => $hash, 'ai_sections' => $doc['ai_sections']];
    }
}
