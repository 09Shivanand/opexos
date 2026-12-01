<?php

namespace App\Modules\Engagement\Actions;

use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Engagement\Models\Project;
use App\Support\Exceptions\DomainRuleViolation;
use Illuminate\Support\Facades\DB;

final class TransitionProject
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(Project $project, string $to): Project
    {
        return DB::transaction(function () use ($project, $to) {
            $project = Project::query()->lockForUpdate()->findOrFail($project->id);
            $from = $project->status;

            if (! in_array($to, Project::TRANSITIONS[$from] ?? [], true)) {
                throw new DomainRuleViolation("A project cannot go from {$from} to {$to}.", 'invalid_transition');
            }
            if ($to === 'completed' && $project->studies()->whereNotIn('status', \App\Modules\Engagement\Models\Study::CLOSED)->exists()) {
                throw new DomainRuleViolation('Complete or cancel all studies before completing the project.', 'open_studies');
            }

            $project->forceFill(['status' => $to])->save();
            $this->audit->record('project.status_changed', $project, ['status' => $from], ['status' => $to]);

            return $project;
        });
    }
}
