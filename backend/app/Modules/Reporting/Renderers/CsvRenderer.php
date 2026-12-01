<?php

namespace App\Modules\Reporting\Renderers;

use App\Modules\Engagement\Models\Study;
use Illuminate\Support\Facades\DB;

/**
 * Raw observations of the study (or every study of a project): all statuses, so corrections
 * and voids stay visible, with classifications and context. UTF-8 with BOM for Excel.
 */
final class CsvRenderer
{
    public const COLUMNS = ['study_code', 'observation_id', 'status', 'supersedes_id', 'correction_reason', 'voided_reason', 'data_quality', 'data_quality_reason',
        'element_code', 'element', 'cycle_no', 'observer', 'operator_code', 'team', 'shift', 'batch', 'equipment', 'started_at', 'ended_at', 'duration_seconds',
        'performance_rating', 'quantity', 'reject_quantity', 'unit', 'classifications', 'notes', 'captured_at', 'submitted_at'];

    /** @param list<string> $studyIds */
    public function render(array $studyIds): string
    {
        $out = fopen('php://temp', 'w+');
        fwrite($out, "\xEF\xBB\xBF");
        \App\Support\Csv\SafeCsv::put($out, self::COLUMNS);
        $codes = Study::query()->whereIn('id', $studyIds)->pluck('code', 'id');

        DB::table('observations as o')
            ->leftJoin('process_nodes as n', 'n.id', '=', 'o.process_node_id')
            ->leftJoin('study_elements as e', 'e.id', '=', 'o.study_element_id')
            ->leftJoin('users as u', 'u.id', '=', 'o.observer_id')
            ->leftJoin('operators as op', 'op.id', '=', 'o.operator_id')
            ->leftJoin('teams as t', 't.id', '=', 'o.team_id')
            ->leftJoin('shifts as s', 's.id', '=', 'o.shift_id')
            ->leftJoin('batches as b', 'b.id', '=', 'o.batch_id')
            ->leftJoin('equipment as q', 'q.id', '=', 'o.equipment_id')
            ->whereIn('o.study_id', $studyIds)->where('o.status', '!=', 'draft')
            ->orderBy('o.study_id')->orderBy('o.started_at')->orderBy('o.id')
            ->selectRaw("o.*, n.code as element_code, coalesce(n.name, e.name) as element_name, u.name as observer_name, op.code as operator_code, t.name as team_name,
                         s.name as shift_name, b.batch_no, q.code as equipment_code,
                         (select string_agg(sc.name || ': ' || v.label, '; ' order by sc.name) from observation_classifications oc
                            join classification_values v on v.id = oc.value_id join classification_schemes sc on sc.id = oc.scheme_id
                            where oc.observation_id = o.id and oc.source in ('human','default')) as classes")
            ->chunk(2000, function ($rows) use ($out, $codes) {
                foreach ($rows as $r) {
                    \App\Support\Csv\SafeCsv::put($out, [
                        $codes[$r->study_id] ?? '', $r->id, $r->status, $r->supersedes_id, self::safe($r->correction_reason), self::safe($r->voided_reason), $r->data_quality, self::safe($r->data_quality_reason),
                        self::safe($r->element_code), self::safe($r->element_name), $r->cycle_no, self::safe($r->observer_name), self::safe($r->operator_code), self::safe($r->team_name),
                        self::safe($r->shift_name), self::safe($r->batch_no), self::safe($r->equipment_code),
                        self::iso($r->started_at), self::iso($r->ended_at), number_format($r->duration_ms / 1000, 3, '.', ''), $r->performance_rating, $r->quantity, $r->reject_quantity, self::safe($r->unit),
                        self::safe($r->classes), self::safe($r->notes), self::iso($r->captured_at), self::iso($r->submitted_at),
                    ]);
                }
            });
        rewind($out);
        $csv = (string) stream_get_contents($out);
        fclose($out);

        return $csv;
    }

    private static function iso(?string $ts): ?string
    {
        return $ts ? \Carbon\CarbonImmutable::parse($ts)->utc()->format('Y-m-d\TH:i:s.v\Z') : null;
    }

    /** Neutralise spreadsheet formula injection in free text. */
    private static function safe(?string $s): ?string
    {
        return \App\Support\Csv\SafeCsv::cell($s);
    }
}
