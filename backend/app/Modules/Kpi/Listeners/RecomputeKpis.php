<?php

namespace App\Modules\Kpi\Listeners;

use App\Modules\Analysis\Events\StudyAnalysisUpdated;
use App\Modules\Engagement\Models\Project;
use App\Modules\Engagement\Models\Study;
use App\Modules\Kpi\Services\KpiService;

/** After a study's analysis is rebuilt (already on the aggregation queue), refresh its KPIs. */
final class RecomputeKpis
{
    public function __construct(private readonly KpiService $kpis) {}

    public function handle(StudyAnalysisUpdated $event): void
    {
        $study = Study::query()->find($event->studyId);
        if (! $study) {
            return;
        }
        $this->kpis->computeForStudy($study);
        $project = Project::query()->find($study->project_id);
        if ($project) {
            $this->kpis->computeForProject($project);
        }
    }
}
