<?php

namespace App\Modules\Engagement\Policies;

use App\Modules\Engagement\Models\Project;
use App\Modules\Engagement\Models\Study;
use App\Modules\Identity\Models\User;

/**
 * Studies: organization-scoped, plus membership for field roles. Consultants (studies.manage
 * without projects.manage) manage only studies they lead, and create studies only in
 * projects they belong to.
 */
final class StudyPolicy
{
    /** Team roles that run the study day to day. */
    public const RUNNING_ROLES = ['lead', 'project_manager', 'industrial_engineer', 'analyst'];

    public function viewAny(User $user): bool
    {
        return $user->hasPermission('studies.view');
    }

    public function view(User $user, Study $study): bool
    {
        if ($user->tenant_id !== $study->tenant_id || ! $user->hasPermission('studies.view', $study->organization_id)) {
            return false;
        }

        return ! Study::membershipRestricted($user) || $study->isMember($user);
    }

    public function create(User $user, Project $project): bool
    {
        if (! $user->hasPermission('studies.manage', $project->organization_id)) {
            return false;
        }

        return $user->hasPermission('projects.manage', $project->organization_id)
            || $project->members()->where('user_id', $user->id)->exists();
    }

    public function update(User $user, Study $study): bool
    {
        if ($user->tenant_id !== $study->tenant_id || ! $user->hasPermission('studies.manage', $study->organization_id)) {
            return false;
        }

        // The people running the study day to day (lead, PM, IE, analyst on the team) may manage it.
        return $user->hasPermission('projects.manage', $study->organization_id)
            || $study->members()->where('user_id', $user->id)->whereIn('role', self::RUNNING_ROLES)->exists();
    }

    public function delete(User $user, Study $study): bool
    {
        return $this->update($user, $study);
    }

    public function review(User $user, Study $study): bool
    {
        return $this->view($user, $study) && $user->hasPermission('studies.review', $study->organization_id);
    }

    /** Analysis and results: study viewers with analysis.view; viewers only once in review. */
    public function analyse(User $user, Study $study): bool
    {
        return $this->view($user, $study)
            && $user->hasPermission('analysis.view', $study->organization_id)
            && $study->resultsVisibleTo($user);
    }

    public function observe(User $user, Study $study): bool
    {
        return $user->tenant_id === $study->tenant_id
            && $user->hasPermission('studies.observe', $study->organization_id)
            && $study->isMember($user);
    }
}
