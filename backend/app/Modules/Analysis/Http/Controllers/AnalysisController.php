<?php

namespace App\Modules\Analysis\Http\Controllers;

use App\Modules\Analysis\Jobs\RecomputeStudyAnalysis;
use App\Modules\Analysis\Services\AnalysisCache;
use App\Modules\Analysis\Services\StudyAnalysisService;
use App\Modules\Engagement\Models\Study;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

final class AnalysisController
{
    public function __construct(private readonly AnalysisCache $cache) {}

    public function show(Request $request, string $study, string $kind): JsonResponse
    {
        abort_unless(in_array($kind, StudyAnalysisService::KINDS, true), 404);
        $model = $this->study($study);
        Gate::authorize('analyse', $model);
        if (! $model->methodology()->supports($kind)) {
            throw new \App\Support\Exceptions\DomainRuleViolation('“'.$kind.'” analysis does not apply to a '.$model->methodology()->name().'.', 'analysis_not_applicable');
        }

        $v = $request->validate([
            'element' => ['sometimes', 'array', 'max:200'],
            'element.*' => ['string', 'regex:/^(node|element):[0-9a-f-]{36}$/'],
            'operator_id' => ['sometimes', 'uuid'],
            'shift_id' => ['sometimes', 'uuid'],
            'batch_id' => ['sometimes', 'uuid'],
            'observer_id' => ['sometimes', 'uuid'],
            'equipment_id' => ['sometimes', 'uuid'],
            'team_id' => ['sometimes', 'uuid'],
            'from' => ['sometimes', 'date'],
            'to' => ['sometimes', 'date', 'after_or_equal:from'],
            'group_by' => ['sometimes', 'in:'.implode(',', array_keys(StudyAnalysisService::DIMENSIONS))],
            'dimension' => ['sometimes', 'in:'.implode(',', array_keys(StudyAnalysisService::DIMENSIONS))],
            'include_outliers' => ['sometimes', 'in:0,1,true,false'],
        ]);
        $filters = array_intersect_key($v, array_flip(['element', 'operator_id', 'shift_id', 'batch_id', 'observer_id', 'equipment_id', 'team_id', 'from', 'to']));
        $options = array_intersect_key($v, array_flip(['group_by', 'dimension']));
        if (isset($v['include_outliers'])) {
            $options['include_outliers'] = in_array($v['include_outliers'], ['1', 'true'], true);
        }

        $result = $this->cache->get($model, $kind, $filters, $options);

        return ApiResponse::ok($result['data'], null, ['stale' => $result['stale'], 'computed_at' => $result['computed_at'], 'cache' => $result['status']]);
    }

    public function recompute(string $study): JsonResponse
    {
        $model = $this->study($study);
        abort_unless(Gate::check('update', $model) || Gate::check('review', $model), 403);
        RecomputeStudyAnalysis::dispatch($model->id, $model->tenant_id);

        return ApiResponse::ok(['queued' => true], 'Analysis recompute queued.', [], 202);
    }

    private function study(string $id): Study
    {
        abort_unless(Str::isUuid($id), 404);

        return Study::query()->findOrFail($id);
    }
}
