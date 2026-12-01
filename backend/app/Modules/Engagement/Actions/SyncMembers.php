<?php

namespace App\Modules\Engagement\Actions;

use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Engagement\Models\Project;
use App\Modules\Engagement\Models\ProjectMember;
use App\Modules\Engagement\Models\Study;
use App\Modules\Engagement\Models\StudyMember;
use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Services\Notifier;
use App\Support\Exceptions\DomainRuleViolation;
use Illuminate\Support\Facades\DB;

/**
 * Replaces the team of a project or a study and notifies people who were added.
 */
final class SyncMembers
{
    public function __construct(private readonly Notifier $notifier, private readonly AuditLogger $audit) {}

    /** @param list<array{user_id: string, role: string}> $members */
    public function project(Project $project, array $members): void
    {
        DB::transaction(function () use ($project, $members) {
            $before = $project->members()->pluck('role', 'user_id')->all();
            $after = collect($members)->pluck('role', 'user_id')->all();

            ProjectMember::query()->where('project_id', $project->id)->whereNotIn('user_id', array_keys($after))->get()->each->delete();
            foreach ($after as $userId => $role) {
                $m = ProjectMember::query()->firstOrNew(['project_id' => $project->id, 'user_id' => $userId]);
                $m->role = $role;
                $m->save();
            }

            foreach (array_diff_key($after, $before) as $userId => $role) {
                $user = User::query()->find($userId);
                if ($user) {
                    $this->notifier->notify($user, 'project.member_added', "You were added to the project {$project->name}", "Your role: ".str_replace('_', ' ', $role).'.', "/projects/{$project->id}");
                }
            }
            if ($before != $after) {
                $this->audit->record('project.members_changed', $project, ['members' => $before], ['members' => $after]);
            }
        });
    }

    /** @param list<array{user_id: string, role: string}> $members */
    public function study(Study $study, array $members): void
    {
        DB::transaction(function () use ($study, $members) {
            $before = $study->members()->pluck('role', 'user_id')->all();
            $after = collect($members)->pluck('role', 'user_id')->all();

            foreach (array_keys($after) as $userId) {
                $user = User::query()->find($userId);
                if (! $user || ! $user->isActive()) {
                    throw new DomainRuleViolation('Only active users can join a study.', 'inactive_user');
                }
                if ($after[$userId] === 'observer' && ! $user->hasPermission('studies.observe', $study->organization_id)) {
                    throw new DomainRuleViolation("{$user->name} does not have permission to capture observations.", 'cannot_observe');
                }
            }

            StudyMember::query()->where('study_id', $study->id)->whereNotIn('user_id', array_keys($after))->get()->each->delete();
            foreach ($after as $userId => $role) {
                $m = StudyMember::query()->firstOrNew(['study_id' => $study->id, 'user_id' => $userId]);
                $m->role = $role;
                $m->save();
            }

            foreach (array_diff_key($after, $before) as $userId => $role) {
                $this->notifier->notify(User::query()->find($userId), 'study.member_added', "You were added to the study {$study->name}", "Your role: {$role}.", "/studies/{$study->id}");
            }
            if ($before != $after) {
                $this->audit->record('study.members_changed', $study, ['members' => $before], ['members' => $after]);
            }
        });
    }
}
