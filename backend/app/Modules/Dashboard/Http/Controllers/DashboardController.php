<?php

namespace App\Modules\Dashboard\Http\Controllers;

use App\Modules\Analysis\Services\AnalysisCache;
use App\Modules\Engagement\Models\Project;
use App\Modules\Engagement\Models\Study;
use App\Modules\Engagement\Models\StudyMember;
use App\Modules\Identity\Models\User;
use App\Modules\Improvement\Models\Action;
use App\Modules\Improvement\Models\Benefit;
use App\Modules\Improvement\Models\Finding;
use App\Modules\Improvement\Models\Opportunity;
use App\Modules\Organization\Models\OrgUnit;
use App\Modules\Improvement\Models\Recommendation;
use App\Modules\Kpi\Services\KpiService;
use App\Support\Http\ApiResponse;
use App\Support\Tenancy\TenantRule;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * Role dashboards. Every block reads through the same visibility scopes as the lists, so a
 * viewer's dashboard never shows a draft finding or an unreviewed study.
 */
final class DashboardController
{
    public function __construct(private readonly KpiService $kpis, private readonly AnalysisCache $analysis) {}

    /** Programme view: projects, studies, KPIs, major findings, actions, benefits. */
    public function executive(Request $request): JsonResponse
    {
        $user = $request->user();
        $f = $request->validate([
            'organization_id' => ['sometimes', 'uuid', TenantRule::exists('organizations')],
            'org_unit_id' => ['sometimes', 'uuid', TenantRule::exists('org_units')],
        ]);
        $org = fn (Builder $q, string $col = 'organization_id') => $q->when($f['organization_id'] ?? null, fn ($w, $id) => $w->where($q->qualifyColumn($col), $id));

        $projects = $org(Project::query()->visibleTo($user, 'projects.view'))->when($f['org_unit_id'] ?? null, fn ($q, $u) => $q->where('primary_org_unit_id', $u));
        $projectStatus = (clone $projects)->selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status');
        $projectIds = (clone $projects)->pluck('id');

        $studies = Study::query()->visibleToUser($user)->whereIn('project_id', $projectIds)->when($f['org_unit_id'] ?? null, fn ($q, $u) => $q->where('org_unit_id', $u));
        $studyStatus = (clone $studies)->selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status');
        $studyTotal = (int) $studyStatus->sum();
        $studyIds = (clone $studies)->pluck('id');

        // Key KPIs across projects: latest project value per definition and project.
        $kpiRows = [];
        if ($user->hasPermission('kpis.view')) {
            foreach (Project::query()->whereIn('id', $projectIds)->whereIn('status', ['active', 'on_hold', 'completed'])->orderBy('name')->limit(12)->get() as $p) {
                foreach ($this->kpis->latest('project', $p->id, true) as $k) {
                    $kpiRows[$k['definition']['code']]['definition'] = $k['definition'];
                    $kpiRows[$k['definition']['code']]['projects'][] = ['project' => ['id' => $p->id, 'code' => $p->code, 'name' => $p->name], 'value' => $k['value'], 'status' => $k['status'], 'trend' => $k['trend']];
                }
            }
        }

        $findings = Finding::query()->visibleToUser($user)->whereIn('study_id', $studyIds);
        $findingStatus = (clone $findings)->selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status');
        $major = (clone $findings)->whereIn('status', Finding::PUBLISHED)
            ->whereIn('severity_value_id', DB::table('classification_values')->whereIn('semantic', ['high', 'critical'])->select('id'))
            ->with(['severity', 'study'])->latest('reviewed_at')->limit(8)->get();

        $actions = Action::query()->visibleToUser($user)->when($f['organization_id'] ?? null, fn ($q, $id) => $q->where('organization_id', $id))
            ->whereIn('recommendation_id', Recommendation::query()->whereIn('finding_id', Finding::query()->whereIn('study_id', $studyIds)->select('id'))->select('id'));
        $actionStatus = (clone $actions)->selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status');
        $overdue = (clone $actions)->overdue()->with('owner')->orderBy('due_on')->limit(10)->get();

        $benefits = Benefit::query()->whereIn('action_id', (clone $actions)->select('id'));
        $byCurrency = (clone $benefits)->whereNotNull('currency')->selectRaw('currency, sum(annual_value) expected, sum(case when verified_at is not null then annual_value else 0 end) realised, count(*) n, count(verified_at) verified')
            ->groupBy('currency')->get()->map(fn ($r) => ['currency' => $r->currency, 'expected_annual' => (float) $r->expected, 'realised_annual' => (float) $r->realised, 'count' => (int) $r->n, 'verified' => (int) $r->verified]);

        return ApiResponse::ok([
            'projects' => ['total' => (int) $projectStatus->sum(), 'active' => (int) ($projectStatus['active'] ?? 0), 'by_status' => (object) $projectStatus->map(fn ($c) => (int) $c)->all()],
            'studies' => [
                'total' => $studyTotal,
                'in_progress' => (int) ($studyStatus['in_progress'] ?? 0),
                'completed' => (int) (($studyStatus['completed'] ?? 0) + ($studyStatus['archived'] ?? 0)),
                'completion' => $studyTotal ? round((($studyStatus['completed'] ?? 0) + ($studyStatus['archived'] ?? 0)) / $studyTotal, 3) : null,
                'by_status' => (object) $studyStatus->map(fn ($c) => (int) $c)->all(),
            ],
            'kpis' => array_values($kpiRows),
            'findings' => [
                'by_status' => (object) $findingStatus->map(fn ($c) => (int) $c)->all(),
                'major' => $major->map(fn (Finding $x) => ['id' => $x->id, 'title' => $x->title, 'severity' => $x->severity?->label, 'severity_semantic' => $x->severity?->semantic, 'study' => ['id' => $x->study_id, 'code' => $x->study?->code, 'name' => $x->study?->name], 'status' => $x->status])->values(),
            ],
            'actions' => [
                'by_status' => (object) $actionStatus->map(fn ($c) => (int) $c)->all(),
                'open' => (int) collect(Action::ACTIVE)->sum(fn ($s) => $actionStatus[$s] ?? 0),
                'overdue_count' => (clone $actions)->overdue()->count(),
                'overdue' => $overdue->map(fn (Action $a) => ['id' => $a->id, 'title' => $a->title, 'owner' => $a->owner?->name ?? $a->owner_name, 'due_on' => $a->due_on?->toDateString(), 'days_overdue' => (int) $a->due_on->diffInDays(today())])->values(),
            ],
            'benefits' => ['by_currency' => $byCurrency->values(), 'count' => (clone $benefits)->count(), 'verified' => (clone $benefits)->whereNotNull('verified_at')->count()],
        ]);
    }

    /** My studies, today's capture, what waits for my review, my actions. */
    public function consultant(Request $request): JsonResponse
    {
        $user = $request->user();
        $today = CarbonImmutable::today();
        $memberOf = StudyMember::query()->where('user_id', $user->id)->pluck('role', 'study_id');
        $studies = Study::query()->visibleToUser($user)->whereIn('id', $memberOf->keys())->whereNotIn('status', Study::CLOSED)->with('project')->orderBy('ends_on')->limit(20)->get();
        $counts = DB::table('observations')->whereIn('study_id', $studies->pluck('id'))->whereIn('status', ['draft', 'submitted'])
            ->selectRaw('study_id, count(*) total, sum(case when captured_at >= ? then 1 else 0 end) today, max(captured_at) last_at', [$today])
            ->groupBy('study_id')->get()->keyBy('study_id');

        $findingsToReview = Finding::query()->visibleToUser($user)->where('status', 'in_review')->where('created_by', '!=', $user->id)->get()
            ->filter(fn (Finding $x) => Gate::forUser($user)->check('review', $x))->take(20);
        $recsToApprove = Recommendation::query()->visibleToUser($user)->where('status', 'accepted')->get()->filter(fn ($r) => Gate::forUser($user)->check('approve', $r))->take(20);
        $aiToReview = Recommendation::query()->visibleToUser($user)->where('status', 'proposed')->get()->filter(fn ($r) => Gate::forUser($user)->check('review', $r))->take(20);
        $pendingClassifications = $user->hasPermission('ai.review')
            ? DB::table('observation_classifications as oc')->join('observations as o', 'o.id', '=', 'oc.observation_id')->whereIn('o.study_id', $studies->pluck('id'))
                ->where('oc.source', 'ai')->where('oc.review_status', 'pending')->count()
            : 0;

        $myActions = Action::query()->where('owner_id', $user->id)->whereIn('status', [...Action::ACTIVE, 'completed'])->orderByRaw('due_on asc nulls last')->limit(20)->get();

        return ApiResponse::ok([
            'studies' => $studies->map(fn (Study $s) => [
                'id' => $s->id, 'code' => $s->code, 'name' => $s->name, 'method' => $s->method, 'status' => $s->status, 'role' => $memberOf[$s->id] ?? null,
                'project' => ['id' => $s->project_id, 'name' => $s->project?->name],
                'planned' => $s->planned_observation_count,
                'captured' => (int) ($counts[$s->id]->total ?? 0),
                'captured_today' => (int) ($counts[$s->id]->today ?? 0),
                'progress' => $s->planned_observation_count ? min(1, round(($counts[$s->id]->total ?? 0) / $s->planned_observation_count, 3)) : null,
                'last_capture_at' => isset($counts[$s->id]->last_at) ? CarbonImmutable::parse($counts[$s->id]->last_at)->toIso8601String() : null,
                'ends_on' => $s->ends_on?->toDateString(),
            ])->values(),
            'review' => [
                'findings' => $findingsToReview->map(fn ($x) => ['id' => $x->id, 'title' => $x->title, 'submitted_at' => $x->submitted_at?->toIso8601String()])->values(),
                'recommendations' => $recsToApprove->map(fn ($x) => ['id' => $x->id, 'title' => $x->title, 'origin' => $x->origin])->values(),
                'ai_suggestions' => $aiToReview->map(fn ($x) => ['id' => $x->id, 'title' => $x->title])->values(),
                'ai_classifications' => $pendingClassifications,
            ],
            'actions' => $myActions->map(fn (Action $a) => ['id' => $a->id, 'title' => $a->title, 'status' => $a->status, 'due_on' => $a->due_on?->toDateString(), 'overdue' => $a->isOverdue()])->values(),
        ]);
    }

    /**
     * Site view: one org unit and everything below it — studies by methodology and status,
     * KPI highlights of published studies, findings, actions, estimated opportunities and
     * realised benefits. Estimates and realised values are never added together.
     */
    public function site(Request $request, string $orgUnit): JsonResponse
    {
        abort_unless(Str::isUuid($orgUnit), 404);
        $unit = OrgUnit::query()->with('levelType')->findOrFail($orgUnit);
        Gate::authorize('view', $unit);
        $user = $request->user();

        $unitIds = OrgUnit::query()->where('path', 'like', $unit->path.'%')->pluck('id');
        $studies = Study::query()->visibleToUser($user)->whereIn('org_unit_id', $unitIds);
        $studyIds = (clone $studies)->pluck('id');
        $byStatus = (clone $studies)->selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status');
        $byMethod = (clone $studies)->selectRaw('method, count(*) c')->groupBy('method')->pluck('c', 'method');

        $highlights = [];
        $showKpis = $user->hasPermission('kpis.view', $unit->organization_id);
        foreach ((clone $studies)->whereIn('status', Study::RESULTS_PUBLISHED)->with('orgUnit')->latest('updated_at')->limit(8)->get() as $s) {
            if (! Gate::forUser($user)->check('analyse', $s)) {
                continue;
            }
            $highlights[] = [
                'study' => ['id' => $s->id, 'code' => $s->code, 'name' => $s->name, 'method' => $s->method, 'status' => $s->status, 'unit' => $s->orgUnit?->name],
                'kpis' => $showKpis ? array_slice($this->kpis->latest('study', $s->id, true), 0, 6) : [],
            ];
        }

        $findings = Finding::query()->visibleToUser($user)->whereIn('study_id', $studyIds);
        $bySeverity = (clone $findings)->whereIn('findings.status', Finding::PUBLISHED)->leftJoin('classification_values as v', 'v.id', '=', 'findings.severity_value_id')
            ->selectRaw("coalesce(v.label, 'Not rated') as severity, coalesce(v.semantic, 'none') as semantic, count(*) c")->groupBy('v.label', 'v.semantic')->get();

        $actions = Action::query()->visibleToUser($user)
            ->whereIn('recommendation_id', Recommendation::query()->whereIn('finding_id', (clone $findings)->select('findings.id'))->select('id'));
        $actionStatus = (clone $actions)->selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status');

        $opportunities = Opportunity::query()->whereIn('finding_id', (clone $findings)->whereIn('findings.status', Finding::PUBLISHED)->select('findings.id'))->where('status', '!=', 'withdrawn')
            ->selectRaw('coalesce(currency, value_unit) as unit, method, sum(estimated_value) v, count(*) n')->groupBy('currency', 'value_unit', 'method')->get();
        $benefits = Benefit::query()->whereIn('action_id', (clone $actions)->select('id'))->whereNotNull('currency')
            ->selectRaw('currency, sum(annual_value) expected, sum(case when verified_at is not null then annual_value else 0 end) realised')->groupBy('currency')->get();

        return ApiResponse::ok([
            'site' => ['id' => $unit->id, 'code' => $unit->code, 'name' => $unit->name, 'level' => $unit->levelType?->name, 'organization_id' => $unit->organization_id, 'units' => $unitIds->count()],
            'studies' => [
                'total' => (int) $byStatus->sum(),
                'by_status' => (object) $byStatus->map(fn ($c) => (int) $c)->all(),
                'by_methodology' => (object) $byMethod->map(fn ($c) => (int) $c)->all(),
            ],
            'highlights' => $highlights,
            'findings' => ['by_severity' => $bySeverity->map(fn ($r) => ['severity' => $r->severity, 'semantic' => $r->semantic, 'count' => (int) $r->c])->values()],
            'actions' => [
                'by_status' => (object) $actionStatus->map(fn ($c) => (int) $c)->all(),
                'open' => (int) collect(Action::ACTIVE)->sum(fn ($st) => $actionStatus[$st] ?? 0),
                'overdue' => (clone $actions)->overdue()->count(),
            ],
            'opportunities' => [
                'label' => 'Estimated opportunity — not a realised saving',
                'totals' => $opportunities->map(fn ($r) => ['method' => $r->method, 'unit' => $r->unit, 'estimated' => round((float) $r->v, 2), 'count' => (int) $r->n])->values(),
            ],
            'benefits' => $benefits->map(fn ($r) => ['currency' => $r->currency, 'expected_annual' => (float) $r->expected, 'realised_annual' => (float) $r->realised])->values(),
        ]);
    }

    public function project(Request $request, string $project): JsonResponse
    {
        abort_unless(Str::isUuid($project), 404);
        $p = Project::query()->findOrFail($project);
        Gate::authorize('view', $p);
        $user = $request->user();

        $studies = Study::query()->visibleToUser($user)->where('project_id', $p->id)->orderBy('code')->get();
        $counts = DB::table('observations')->whereIn('study_id', $studies->pluck('id'))->where('status', 'submitted')->selectRaw('study_id, count(*) c')->groupBy('study_id')->pluck('c', 'study_id');
        $findings = Finding::query()->visibleToUser($user)->where('project_id', $p->id);
        $bySeverity = (clone $findings)->leftJoin('classification_values as v', 'v.id', '=', 'findings.severity_value_id')
            ->selectRaw("coalesce(v.label, 'Not rated') as severity, coalesce(v.semantic, 'none') as semantic, count(*) c")->groupBy('v.label', 'v.semantic')->get();
        $recs = Recommendation::query()->visibleToUser($user)->whereIn('finding_id', (clone $findings)->select('findings.id'));
        $actions = Action::query()->visibleToUser($user)->whereIn('recommendation_id', (clone $recs)->select('id'))->get(['id', 'status', 'created_at', 'completed_at', 'due_on']);

        return ApiResponse::ok([
            'project' => ['id' => $p->id, 'code' => $p->code, 'name' => $p->name, 'status' => $p->status, 'starts_on' => $p->starts_on?->toDateString(), 'ends_on' => $p->ends_on?->toDateString()],
            'studies' => $studies->map(fn (Study $s) => ['id' => $s->id, 'code' => $s->code, 'name' => $s->name, 'method' => $s->method, 'status' => $s->status, 'planned' => $s->planned_observation_count, 'captured' => (int) ($counts[$s->id] ?? 0), 'progress' => $s->planned_observation_count ? min(1, round(($counts[$s->id] ?? 0) / $s->planned_observation_count, 3)) : null])->values(),
            'kpis' => $user->hasPermission('kpis.view', $p->organization_id) ? $this->kpis->latest('project', $p->id, true) : [],
            'findings' => ['by_severity' => $bySeverity->map(fn ($r) => ['severity' => $r->severity, 'semantic' => $r->semantic, 'count' => (int) $r->c])->values(), 'total' => (clone $findings)->count()],
            'recommendations' => ['by_status' => (object) (clone $recs)->selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status')->map(fn ($c) => (int) $c)->all()],
            'actions' => ['by_status' => (object) $actions->countBy('status')->all(), 'overdue' => $actions->filter->isOverdue()->count(), 'burndown' => self::burndown($actions)],
        ]);
    }

    public function study(Request $request, string $study): JsonResponse
    {
        abort_unless(Str::isUuid($study), 404);
        $s = Study::query()->with('project')->findOrFail($study);
        Gate::authorize('view', $s);
        $user = $request->user();
        $canAnalyse = Gate::check('analyse', $s);

        $captured = DB::table('observations')->where('study_id', $s->id)->whereIn('status', ['draft', 'submitted'])->count();
        $findings = Finding::query()->visibleToUser($user)->where('study_id', $s->id);

        return ApiResponse::ok([
            'study' => ['id' => $s->id, 'code' => $s->code, 'name' => $s->name, 'method' => $s->method, 'status' => $s->status, 'project' => ['id' => $s->project_id, 'name' => $s->project?->name]],
            'progress' => ['planned' => $s->planned_observation_count, 'captured' => $captured, 'progress' => $s->planned_observation_count ? min(1, round($captured / $s->planned_observation_count, 3)) : null],
            'results_visible' => $canAnalyse,
            'kpis' => $canAnalyse && $user->hasPermission('kpis.view', $s->organization_id) ? $this->kpis->latest('study', $s->id, true) : [],
            'highlights' => $canAnalyse ? $this->analysis->get($s, 'summary')['data'] : null,
            'findings' => (clone $findings)->whereIn('status', ['draft', 'in_review', 'approved'])->with('severity')->latest()->limit(10)->get()
                ->map(fn (Finding $x) => ['id' => $x->id, 'title' => $x->title, 'status' => $x->status, 'severity' => $x->severity?->label, 'severity_semantic' => $x->severity?->semantic, 'origin' => $x->origin])->values(),
            'recommendations' => ['by_status' => (object) Recommendation::query()->visibleToUser($user)->whereIn('finding_id', (clone $findings)->select('id'))
                ->selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status')->map(fn ($c) => (int) $c)->all()],
        ]);
    }

    /**
     * Open actions at the end of each week from the first action to today (max 26 weeks).
     *
     * @param  \Illuminate\Support\Collection<int, Action>  $actions
     * @return list<array{week: string, open: int, planned_open: int}>
     */
    private static function burndown($actions): array
    {
        if ($actions->isEmpty()) {
            return [];
        }
        $start = CarbonImmutable::parse($actions->min('created_at'))->startOfWeek();
        $end = CarbonImmutable::today()->endOfWeek();
        if ($start->diffInWeeks($end) > 26) {
            $start = $end->subWeeks(26)->startOfWeek();
        }
        $out = [];
        for ($w = $start; $w->lte($end); $w = $w->addWeek()) {
            $edge = $w->endOfWeek();
            $open = $actions->filter(fn ($a) => $a->status !== 'cancelled' && $a->created_at->lte($edge) && ($a->completed_at === null || $a->completed_at->gt($edge)))->count();
            $due = $actions->filter(fn ($a) => $a->status !== 'cancelled' && $a->due_on && $a->due_on->gt($edge))->count();
            $out[] = ['week' => $w->toDateString(), 'open' => $open, 'planned_open' => $due];
        }

        return $out;
    }
}
