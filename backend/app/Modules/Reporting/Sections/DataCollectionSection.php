<?php

namespace App\Modules\Reporting\Sections;

use App\Modules\Reporting\Document\ReportContext;
use Illuminate\Support\Facades\DB;

/** Where the numbers come from: period, sessions, observers, and the context covered. */
final class DataCollectionSection extends Section
{
    public function type(): string
    {
        return 'data_collection';
    }

    public function title(ReportContext $c): string
    {
        return 'Data collection';
    }

    protected function blocks(ReportContext $c): ?array
    {
        $study = $c->study();
        if (! $study) {
            return null;
        }
        $valid = DB::table('observations')->where('study_id', $study->id)->where('status', 'submitted')->where('data_quality', '!=', 'excluded');
        $r = (clone $valid)->selectRaw('min(started_at) a, max(started_at) b, count(*) n, count(distinct observer_id) observers, count(distinct batch_id) batches,
            count(distinct shift_id) shifts, count(distinct team_id) teams, count(distinct location_id) locations, count(distinct operator_id) operators,
            count(distinct case_ref) cases, count(distinct date(started_at)) days')->first();
        if (! $r || ! $r->n) {
            return [self::p('No observations have been submitted yet.')];
        }
        $sessions = DB::table('observation_sessions')->where('study_id', $study->id)->selectRaw("count(*) n, string_agg(distinct mode, ', ') modes")->first();
        $plannedSlots = DB::table('sampling_slots')->join('sampling_plans', 'sampling_plans.id', '=', 'sampling_slots.plan_id')->where('sampling_plans.study_id', $study->id)
            ->selectRaw("count(*) total, count(*) filter (where sampling_slots.status = 'captured') captured")->first();
        $nz = fn ($v) => $v ? (string) $v : null;

        return [
            self::facts([
                ['Data source', 'Field observations captured in OpExOS by the study observers'],
                ['Observation period', \Carbon\CarbonImmutable::parse($r->a)->format('j M Y H:i').' – '.\Carbon\CarbonImmutable::parse($r->b)->format('j M Y H:i').' UTC'],
                ['Days with observations', (string) $r->days],
                ['Valid observations', (string) $r->n],
                ['Planned observations', $study->planned_observation_count ? (string) $study->planned_observation_count : null],
                ['Capture sessions', $sessions && $sessions->n ? $sessions->n.' ('.$sessions->modes.')' : null],
                ['Sampling slots captured', $plannedSlots && $plannedSlots->total ? "{$plannedSlots->captured} of {$plannedSlots->total}" : null],
                ['Observers', $nz($r->observers)],
                [$c->term('operator', true), $nz($r->operators)],
                [$c->term('batch', true), $nz($r->batches)],
                [$c->term('shift', true), $nz($r->shifts)],
                [$c->term('team', true), $nz($r->teams)],
                ['Locations', $nz($r->locations)],
                ['Cases', $nz($r->cases)],
            ]),
            self::note('Operators are identified by code. Every figure in this report can be traced to these observations.'),
        ];
    }
}
