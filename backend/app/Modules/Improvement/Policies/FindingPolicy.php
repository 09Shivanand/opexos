<?php

namespace App\Modules\Improvement\Policies;

use App\Modules\Engagement\Models\Study;
use App\Modules\Identity\Models\User;
use App\Modules\Improvement\Models\Finding;
use Illuminate\Support\Facades\Gate;

final class FindingPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('findings.view');
    }

    public function view(User $user, Finding $finding): bool
    {
        if ($user->tenant_id !== $finding->tenant_id || ! $user->hasPermission('findings.view', $finding->organization_id)) {
            return false;
        }
        if (Study::membershipRestricted($user) && ! Study::query()->whereKey($finding->study_id)->first()?->isMember($user)) {
            return false;
        }

        return in_array($finding->status, Finding::PUBLISHED, true) || $this->works($user, $finding->organization_id);
    }

    public function create(User $user, Study $study): bool
    {
        return $user->hasPermission('findings.manage', $study->organization_id) && Gate::forUser($user)->check('analyse', $study);
    }

    public function update(User $user, Finding $finding): bool
    {
        return $this->view($user, $finding) && $user->hasPermission('findings.manage', $finding->organization_id)
            && in_array($finding->status, Finding::EDITABLE_STATUSES, true);
    }

    public function submit(User $user, Finding $finding): bool
    {
        return $this->update($user, $finding);
    }

    /** Approve or reject: findings.approve, and never one's own finding. */
    public function review(User $user, Finding $finding): bool
    {
        return $this->view($user, $finding) && $finding->status === 'in_review'
            && $user->hasPermission('findings.approve', $finding->organization_id)
            && $finding->created_by !== $user->id;
    }

    public function close(User $user, Finding $finding): bool
    {
        return $this->view($user, $finding) && $finding->status === 'approved' && $user->hasPermission('findings.manage', $finding->organization_id);
    }

    public function delete(User $user, Finding $finding): bool
    {
        return $this->update($user, $finding) && $finding->status === 'draft';
    }

    private function works(User $user, string $organizationId): bool
    {
        return $user->hasPermission('findings.manage', $organizationId) || $user->hasPermission('findings.approve', $organizationId);
    }
}
