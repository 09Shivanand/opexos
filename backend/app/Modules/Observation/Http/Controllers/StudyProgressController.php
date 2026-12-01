<?php

namespace App\Modules\Observation\Http\Controllers;

use App\Modules\Engagement\Models\Study;
use App\Modules\Observation\Actions\PlanSampling;
use App\Modules\Observation\Models\ObservationSession;
use App\Modules\Observation\Models\SamplingPlan;
use App\Modules\Observation\Models\SamplingSlot;
use App\Modules\Process\Http\Controllers\StudyElementController;
use App\Support\Http\ApiResponse;
use App\Support\Tenancy\TenantRule;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

final class StudyProgressController
{
    /** Live capture progress: captured vs planned, per observer and per element. */
    public function progress(string $study): JsonResponse
    {
        $model = $this->study($study);
        Gate::authorize('view', $model);

        $base = DB::table('observations')->where('observations.study_id', $model->id)->whereIn('observations.status', ['draft', 'submitted']);
        $total = (clone $base)->count();
        $submitted = (clone $base)->where('observations.status', 'submitted')->count();

        $byObserver = (clone $base)->join('users', 'users.id', '=', 'observations.observer_id')
            ->selectRaw('observations.observer_id, users.name, count(*) as captured, sum(case when observations.status = ? then 1 else 0 end) as submitted, max(observations.captured_at) as last_capture_at', ['submitted'])
            ->groupBy('observations.observer_id', 'users.name')->orderBy('users.name')->get()
            ->map(fn ($r) => ['observer_id' => $r->observer_id, 'name' => $r->name, 'captured' => (int) $r->captured, 'submitted' => (int) $r->submitted, 'last_capture_at' => $r->last_capture_at ? CarbonImmutable::parse($r->last_capture_at)->toIso8601String() : null]);

        $counts = (clone $base)->selectRaw("coalesce('step:' || process_map_step_id::text, 'node:' || process_node_id::text, 'element:' || study_element_id::text) as k, count(*) as c")->groupBy('k')->pluck('c', 'k');
        $byElement = collect(StudyElementController::captureList($model))->map(fn ($e) => ['key' => $e['key'], 'name' => $e['name'], 'code' => $e['code'], 'captured' => (int) ($counts[$e['key']] ?? 0)])->values();

        $openSessions = ObservationSession::query()->where('study_id', $model->id)->where('status', 'open')->count();
        $last = (clone $base)->max('captured_at');

        return ApiResponse::ok([
            'study_id' => $model->id,
            'status' => $model->status,
            'planned' => $model->planned_observation_count,
            'captured' => $total,
            'submitted' => $submitted,
            'progress' => $model->planned_observation_count > 0 ? min(1, round($total / $model->planned_observation_count, 3)) : null,
            'open_sessions' => $openSessions,
            'last_capture_at' => $last ? CarbonImmutable::parse($last)->toIso8601String() : null,
            'by_observer' => $byObserver,
            'by_element' => $byElement,
        ]);
    }

    public function samplingPlan(string $study): JsonResponse
    {
        $model = $this->study($study);
        Gate::authorize('view', $model);
        $plan = SamplingPlan::query()->where('study_id', $model->id)->latest('created_at')->first();
        if (! $plan) {
            return ApiResponse::ok(null);
        }
        PlanSampling::markMissed($plan);
        $slots = SamplingSlot::query()->where('plan_id', $plan->id)->orderBy('planned_at')->get();
        $next = $slots->first(fn ($s) => $s->status === 'due' && $s->planned_at->gte(now()->subSeconds($plan->interval_seconds)));

        return ApiResponse::ok([
            'id' => $plan->id,
            'interval_seconds' => $plan->interval_seconds,
            'randomised' => $plan->randomised,
            'window_start' => $plan->window_start->toIso8601String(),
            'window_end' => $plan->window_end->toIso8601String(),
            'categories_scheme_id' => $plan->categories_scheme_id,
            'counts' => $slots->countBy('status')->all() + ['due' => 0, 'captured' => 0, 'missed' => 0],
            'next_slot' => $next ? ['id' => $next->id, 'planned_at' => $next->planned_at->toIso8601String()] : null,
            'slots' => $slots->take(500)->map(fn ($s) => ['id' => $s->id, 'planned_at' => $s->planned_at->toIso8601String(), 'status' => $s->status, 'observation_id' => $s->observation_id])->values(),
        ]);
    }

    public function createSamplingPlan(Request $request, string $study, PlanSampling $plan): JsonResponse
    {
        $model = $this->study($study);
        Gate::authorize('update', $model);
        $data = $request->validate([
            'window_start' => ['required', 'date'],
            'window_end' => ['required', 'date', 'after:window_start'],
            'interval_seconds' => ['nullable', 'integer', 'min:30', 'max:7200'],
            'randomised' => ['nullable', 'boolean'],
            'categories_scheme_id' => ['nullable', 'uuid', TenantRule::exists('classification_schemes')],
        ]);
        $created = $plan->handle(
            $model,
            CarbonImmutable::parse($data['window_start']),
            CarbonImmutable::parse($data['window_end']),
            (int) ($data['interval_seconds'] ?? $model->settings['sampling_interval_seconds'] ?? 300),
            (bool) ($data['randomised'] ?? $model->settings['randomised'] ?? true),
            $data['categories_scheme_id'] ?? ($model->settings['schemes']['sampling_category'] ?? null),
            $request->user()->id,
        );

        return ApiResponse::created(['id' => $created->id, 'slots' => $created->slots()->count()], 'Sampling schedule created.');
    }

    private function study(string $id): Study
    {
        abort_unless(Str::isUuid($id), 404);

        return Study::query()->findOrFail($id);
    }
}
