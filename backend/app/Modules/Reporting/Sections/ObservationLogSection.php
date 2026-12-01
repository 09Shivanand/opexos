<?php

namespace App\Modules\Reporting\Sections;

use App\Modules\Reporting\Document\ReportContext;
use Illuminate\Support\Facades\DB;

/** The valid observations, in time order. PDF prints the first rows; XLSX carries all of them. */
final class ObservationLogSection extends Section
{
    public const PDF_LIMIT = 400;

    public function type(): string
    {
        return 'observation_log';
    }

    public function title(ReportContext $c): string
    {
        return $c->term('observation').' log';
    }

    protected function blocks(ReportContext $c): ?array
    {
        $study = $c->study();
        if (! $study) {
            return null;
        }
        $rows = DB::table('observations as o')
            ->leftJoin('process_nodes as n', 'n.id', '=', 'o.process_node_id')
            ->leftJoin('study_elements as e', 'e.id', '=', 'o.study_element_id')
            ->leftJoin('users as u', 'u.id', '=', 'o.observer_id')
            ->leftJoin('operators as op', 'op.id', '=', 'o.operator_id')
            ->leftJoin('batches as b', 'b.id', '=', 'o.batch_id')
            ->where('o.study_id', $study->id)->where('o.status', 'submitted')->where('o.data_quality', '!=', 'excluded')
            ->orderBy('o.started_at')->limit(20000)
            ->selectRaw("o.started_at, coalesce(n.code || ' ' || n.name, e.name) as element, o.cycle_no, u.name as observer, op.code as operator, b.batch_no,
                         o.duration_ms, o.performance_rating, o.data_quality,
                         (select string_agg(v.label, ', ' order by s.name) from observation_classifications oc join classification_values v on v.id = oc.value_id
                            join classification_schemes s on s.id = oc.scheme_id where oc.observation_id = o.id and oc.source in ('human','default')) as classes")
            ->get();
        if ($rows->isEmpty()) {
            return null;
        }

        return [self::table(
            [['at', 'Started', 'datetime'], ['element', $c->term('element')], ['cycle', ucfirst($c->term('cycle')), 'integer'], ['observer', 'Observer'], ['operator', $c->term('operator')], ['batch', $c->term('batch')],
                ['dur', 'Duration (s)', 'number:1'], ['rating', 'Rating', 'integer'], ['classes', 'Classification'], ['q', 'Quality']],
            $rows->map(fn ($r) => [\Carbon\CarbonImmutable::parse($r->started_at)->toIso8601String(), $r->element, $r->cycle_no, $r->observer, $r->operator, $r->batch_no, $r->duration_ms / 1000, $r->performance_rating, $r->classes, $r->data_quality])->all(),
            $rows->count().' valid observations.',
        ) + ['pdf_limit' => self::PDF_LIMIT]];
    }
}
