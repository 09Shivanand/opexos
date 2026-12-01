<?php

namespace App\Modules\Reporting\Sections;

use App\Modules\Reporting\Document\ReportContext;

final class CoverSection extends Section
{
    public function type(): string
    {
        return 'cover';
    }

    public function title(ReportContext $c): string
    {
        return $c->isStudy() ? $c->study()->name : $c->project()->name;
    }

    protected function blocks(ReportContext $c): array
    {
        $project = $c->project();
        $study = $c->study();
        $blocks = [self::facts([
            ['Customer', $c->organization->name],
            [$c->term('project'), "{$project->code} — {$project->name}"],
            [$c->term('study'), $study ? "{$study->code} — {$study->name}" : null],
            ['Method', $study ? self::methodLabel($study->method) : null],
            ['Period', self::period($study?->starts_on ?? $project->starts_on, $study?->ends_on ?? $project->ends_on)],
            ['Prepared by', $c->branding['company_name']],
            ['Analyst', self::analyst($c)],
            ['Report version', (string) $c->version],
            ['Generated', $c->generatedAt->format('j M Y, H:i').' UTC'],
            ['Classification', $c->branding['confidentiality_label']],
        ])];
        if ($study && ! in_array($study->status, \App\Modules\Engagement\Models\Study::RESULTS_PUBLISHED, true)) {
            $blocks[] = self::note('Interim report: this study is still '.str_replace('_', ' ', $study->status).'. Figures will change as observations are added and reviewed.');
        }
        if ($ai = $c->aiAssistedSections()) {
            $blocks[] = self::note('Sections drafted with AI assistance and approved by a person: '.implode(', ', array_map(fn ($s) => str_replace('_', ' ', $s), $ai)).'.');
        }

        return $blocks;
    }

    /** The study lead (or industrial engineer); the project manager for project reports. */
    private static function analyst(ReportContext $c): ?string
    {
        if ($study = $c->study()) {
            $m = \App\Modules\Engagement\Models\StudyMember::query()->where('study_id', $study->id)->whereIn('role', ['lead', 'industrial_engineer', 'analyst'])
                ->orderByRaw("CASE role WHEN 'lead' THEN 0 WHEN 'industrial_engineer' THEN 1 ELSE 2 END")->with('user:id,name')->first();

            return $m?->user?->name;
        }

        return \App\Modules\Identity\Models\User::query()->whereKey($c->project()->manager_id)->value('name');
    }

    private static function period($from, $to): ?string
    {
        if (! $from && ! $to) {
            return null;
        }

        return trim(($from?->format('j M Y') ?? '…').' – '.($to?->format('j M Y') ?? 'ongoing'));
    }
}
