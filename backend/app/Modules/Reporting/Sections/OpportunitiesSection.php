<?php

namespace App\Modules\Reporting\Sections;

use App\Modules\Improvement\Models\Opportunity;
use App\Modules\Reporting\Document\ReportContext;

/** Estimated opportunities, clearly separated from realised and validated benefits. */
final class OpportunitiesSection extends Section
{
    public function type(): string
    {
        return 'opportunities';
    }

    public function title(ReportContext $c): string
    {
        return 'Opportunity estimates';
    }

    protected function blocks(ReportContext $c): ?array
    {
        $items = Opportunity::query()->whereIn('finding_id', $c->findings()->pluck('id'))->where('status', '!=', 'withdrawn')->with('finding:id,title')->get();
        if ($items->isEmpty()) {
            return null;
        }
        $totals = $items->whereNotNull('value_unit')->groupBy('value_unit')->map(fn ($g, $unit) => ["Estimated total ({$unit})", number_format($g->sum('estimated_value'), 0)])->values()->all();

        return [
            self::p('These are estimates computed from the stated inputs. They are not realised savings; realised and validated benefits are reported separately once actions are complete.'),
            self::facts($totals),
            self::table([['t', 'Opportunity'], ['f', $c->term('finding')], ['v', 'Estimate', 'number:0'], ['u', 'Unit'], ['b', 'Basis'], ['s', 'Status']],
                $items->map(fn (Opportunity $o) => [$o->title, $o->finding?->title, $o->estimated_value, $o->value_unit, $o->basis, ucfirst($o->status)])->all()),
        ];
    }
}
