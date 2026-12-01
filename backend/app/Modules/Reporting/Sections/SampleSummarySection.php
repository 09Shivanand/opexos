<?php

namespace App\Modules\Reporting\Sections;

use App\Modules\Reporting\Document\ReportContext;
use Illuminate\Support\Facades\DB;

final class SampleSummarySection extends Section
{
    public function type(): string
    {
        return 'sample_summary';
    }

    public function title(ReportContext $c): string
    {
        return 'Sample summary';
    }

    protected function blocks(ReportContext $c): ?array
    {
        $study = $c->study();
        if (! $study) {
            return null;
        }
        $counts = DB::table('observations')->where('study_id', $study->id)->where('status', '!=', 'draft')
            ->selectRaw("count(*) filter (where status = 'submitted' and data_quality <> 'excluded') valid,
                         count(*) filter (where status = 'submitted' and data_quality = 'suspect') suspect,
                         count(*) filter (where status = 'submitted' and data_quality = 'excluded') excluded,
                         count(*) filter (where status = 'superseded') corrected,
                         count(*) filter (where status = 'voided') voided")->first();
        $blocks = [self::facts([
            ['Valid observations', (string) $counts->valid],
            ['Flagged as suspect (included)', (string) $counts->suspect],
            ['Excluded by reviewer', (string) $counts->excluded],
            ['Corrected (originals kept)', (string) $counts->corrected],
            ['Voided', (string) $counts->voided],
        ])];

        $time = $c->analysis('time');
        if ($time && $time['elements']) {
            $rows = array_map(fn ($e) => [trim(($e['element']['code'] ?? '').' '.$e['element']['name']), $e['stats']['n'], $e['suspect_count'], count($e['outliers'])], $time['elements']);
            $blocks[] = self::table([['element', $c->term('element')], ['n', 'Observations', 'integer'], ['suspect', 'Suspect', 'integer'], ['outliers', 'Outliers', 'integer']], $rows, 'Valid observations per '.mb_strtolower($c->term('element')));
        }

        $by = fn (string $col, string $table, string $label) => DB::table('observations as o')->join("{$table} as t", 't.id', '=', "o.{$col}")
            ->where('o.study_id', $study->id)->where('o.status', 'submitted')->where('o.data_quality', '!=', 'excluded')
            ->selectRaw("{$label} as l, count(*) c")->groupBy('l')->orderBy('l')->get()->map(fn ($r) => [$r->l, (int) $r->c])->all();
        foreach ([['observer_id', 'users', 't.name', 'Observer'], ['shift_id', 'shifts', 't.name', $c->term('shift')], ['batch_id', 'batches', 't.batch_no', $c->term('batch')], ['operator_id', 'operators', 't.code', $c->term('operator')]] as [$col, $table, $label, $title]) {
            $rows = $by($col, $table, $label);
            if (count($rows) > 0) {
                $blocks[] = self::table([['k', $title], ['n', 'Observations', 'integer']], $rows);
            }
        }

        return $blocks;
    }
}
