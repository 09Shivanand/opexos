<?php

namespace App\Modules\Reporting\Sections;

use App\Modules\Improvement\Models\Benefit;
use App\Modules\Reporting\Document\ReportContext;

final class BenefitsSection extends Section
{
    public function type(): string
    {
        return 'benefits';
    }

    public function title(ReportContext $c): string
    {
        return 'Benefits';
    }

    protected function blocks(ReportContext $c): ?array
    {
        $benefits = $c->benefits();
        if ($benefits->isEmpty()) {
            return null;
        }
        $totals = $benefits->whereNotNull('currency')->groupBy('currency')->map(fn ($g, $cur) => [
            "Expected per year ({$cur})", number_format($g->sum('annual_value'), 0).' expected · '.number_format($g->whereNotNull('verified_at')->sum('annual_value'), 0).' verified',
        ])->values()->all();

        return [
            self::facts($totals),
            self::table(
                [['d', 'Benefit'], ['kpi', 'KPI'], ['base', 'Baseline', 'number:2'], ['target', 'Target', 'number:2'], ['real', 'Realised', 'number:2'], ['unit', 'Unit'], ['annual', 'Annual value', 'number:0'], ['cur', 'Currency'], ['v', 'Verified']],
                $benefits->map(fn (Benefit $b) => [$b->description, $b->kpi?->name ?? '–', $b->baseline, $b->target, $b->realised, $b->unit, $b->annual_value, $b->currency, $b->verified_at ? $b->verified_at->toDateString() : 'Not yet'])->all(),
            ),
            self::note('A benefit is verified only with evidence: a follow-up study or a note with an attachment.'),
        ];
    }
}
