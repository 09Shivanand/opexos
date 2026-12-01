<?php

namespace App\Modules\Engagement\Actions;

use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Engagement\Models\Study;
use App\Modules\Identity\Models\User;
use App\Modules\Observation\Models\ObservationSession;
use App\Support\Exceptions\DomainRuleViolation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class TransitionStudy
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(Study $study, string $to, User $actor): Study
    {
        return DB::transaction(function () use ($study, $to, $actor) {
            $study = Study::query()->lockForUpdate()->findOrFail($study->id);
            $from = $study->status;

            if (! in_array($to, Study::TRANSITIONS[$from] ?? [], true)) {
                throw new DomainRuleViolation("A study cannot go from {$from} to {$to}.", 'invalid_transition');
            }

            // Signing off results (and reopening signed-off studies) is a review decision.
            if (in_array($to, ['report_generation', 'completed', 'archived'], true) || in_array($from, ['completed', 'archived'], true)) {
                Gate::forUser($actor)->authorize('review', $study);
            } else {
                Gate::forUser($actor)->authorize('update', $study);
            }

            if ($to === 'in_progress' && in_array($from, ['planned', 'scheduled'], true)) {
                if (! $study->members()->where('role', 'observer')->exists()) {
                    throw new DomainRuleViolation('Assign at least one observer before starting the study.', 'no_observers');
                }
                if ($study->method === 'process' && ! \Illuminate\Support\Facades\DB::table('process_maps')->where('study_id', $study->id)->where('status', 'published')->exists()) {
                    throw new DomainRuleViolation('Draw and publish the process map before starting a process study.', 'no_process_map');
                }
                if ($study->method !== 'process' && ! $study->process_node_id) {
                    throw new DomainRuleViolation('Choose the process scope before starting the study.', 'no_scope');
                }
                if ($study->project->status === 'draft') {
                    $study->project->forceFill(['status' => 'active'])->save();
                }
            }
            if ($to === 'scheduled' && (! $study->starts_on || $study->members()->count() === 0)) {
                throw new DomainRuleViolation('A scheduled study needs a start date and a team.', 'not_schedulable');
            }
            if ($to === 'data_collection_complete' && ObservationSession::query()->where('study_id', $study->id)->where('status', 'open')->exists()) {
                throw new DomainRuleViolation('All capture sessions must be submitted before data collection is closed.', 'open_sessions');
            }

            $study->forceFill([
                'status' => $to,
                'completed_at' => $to === 'completed' ? now() : (in_array($to, ['review', 'analysis'], true) ? null : $study->completed_at),
                'archived_at' => $to === 'archived' ? now() : null,
            ])->save();
            $this->audit->record('study.status_changed', $study, ['status' => $from], ['status' => $to]);

            return $study;
        });
    }
}
