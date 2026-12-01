<?php

namespace App\Modules\Kpi\Http\Controllers;

use App\Modules\Engagement\Models\Project;
use App\Modules\Engagement\Models\Study;
use App\Modules\Kpi\Services\KpiService;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

final class KpiValueController
{
    public function __construct(private readonly KpiService $kpis) {}

    public function study(Request $request, string $study): JsonResponse
    {
        abort_unless(Str::isUuid($study), 404);
        $model = Study::query()->findOrFail($study);
        Gate::authorize('analyse', $model);
        abort_unless($request->user()->hasPermission('kpis.view', $model->organization_id), 403);
        if (! \App\Modules\Kpi\Models\KpiValue::query()->where('scope_type', 'study')->where('scope_id', $model->id)->exists()) {
            $this->kpis->computeForStudy($model);
        }

        return ApiResponse::ok($this->kpis->latest('study', $model->id, $request->boolean('hide_no_data')));
    }

    public function project(Request $request, string $project): JsonResponse
    {
        abort_unless(Str::isUuid($project), 404);
        $model = Project::query()->findOrFail($project);
        Gate::authorize('view', $model);
        abort_unless($request->user()->hasPermission('kpis.view', $model->organization_id), 403);
        if (! \App\Modules\Kpi\Models\KpiValue::query()->where('scope_type', 'project')->where('scope_id', $model->id)->exists()) {
            $this->kpis->computeForProject($model);
        }

        return ApiResponse::ok($this->kpis->latest('project', $model->id, $request->boolean('hide_no_data')));
    }
}
