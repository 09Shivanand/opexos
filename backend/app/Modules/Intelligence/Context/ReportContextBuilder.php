<?php

namespace App\Modules\Intelligence\Context;

use App\Modules\Engagement\Models\Project;
use App\Modules\Engagement\Models\Study;
use App\Modules\Improvement\Models\Action;
use App\Modules\Improvement\Models\Finding;
use App\Modules\Improvement\Models\Recommendation;
use App\Modules\Kpi\Models\KpiValue;

/** What a report narrative may draw on: approved findings and recommendations plus computed figures. */
final class ReportContextBuilder
{
    public function __construct(private readonly StudyContextBuilder $study, private readonly DomainContext $domain) {}

    /** @return array<string, mixed> */
    public function build(Study|Project $subject): array
    {
        $isStudy = $subject instanceof Study;
        $findings = Finding::query()->whereIn('status', Finding::PUBLISHED)->with('severity')->withCount('evidence')
            ->where($isStudy ? 'study_id' : 'project_id', $subject->id)->get();
        $recs = Recommendation::query()->whereIn('status', Recommendation::PUBLISHED)->whereIn('finding_id', $findings->pluck('id'))->get();
        $actions = Action::query()->whereIn('recommendation_id', $recs->pluck('id'))->where('status', '!=', 'cancelled')->get();

        $ctx = $isStudy ? $this->study->build($subject, false) : [
            'project' => ['ref' => "project:{$subject->id}", 'code' => $subject->code, 'name' => $subject->name, 'objective' => $subject->objective, 'scope' => $subject->scope],
            'domain' => $this->domain->for($subject->organization_id),
            'studies' => Study::query()->where('project_id', $subject->id)->whereIn('status', Study::RESULTS_PUBLISHED)->get()
                ->map(fn (Study $s) => ['ref' => "study:{$s->id}", 'code' => $s->code, 'name' => $s->name, 'method' => $s->method, 'status' => $s->status])->all(),
            'kpis' => KpiValue::query()->with('definition')->where('scope_type', 'project')->where('scope_id', $subject->id)->whereNotNull('value')
                ->orderByDesc('computed_at')->orderByDesc('id')->get()->unique('kpi_definition_id')
                ->map(fn ($v) => ['ref' => "kpi_value:{$v->id}", 'kpi' => $v->definition->name, 'value' => round($v->value, 2), 'unit' => $v->definition->unit, 'target' => $v->definition->target, 'status' => $v->status])->values()->all(),
        ];
        $ctx['approved_findings'] = $findings->map(fn (Finding $f) => ['ref' => "finding:{$f->id}", 'title' => $f->title, 'description' => $f->description, 'severity' => $f->severity?->label, 'root_cause' => $f->root_cause, 'evidence_items' => $f->evidence_count])->all();
        $ctx['approved_recommendations'] = $recs->map(fn (Recommendation $r) => ['ref' => "recommendation:{$r->id}", 'finding_ref' => "finding:{$r->finding_id}", 'title' => $r->title, 'rationale' => $r->rationale, 'expected_impact' => $r->expected_impact, 'effort' => $r->effort, 'priority' => $r->priority])->all();
        $ctx['actions'] = ['open' => $actions->whereIn('status', Action::ACTIVE)->count(), 'blocked' => $actions->where('status', 'blocked')->count(), 'completed' => $actions->where('status', 'completed')->count(), 'validated' => $actions->whereIn('status', ['validated', 'closed'])->count(), 'overdue' => $actions->filter->isOverdue()->count()];

        return $ctx;
    }
}
