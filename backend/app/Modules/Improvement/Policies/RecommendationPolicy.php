<?php

namespace App\Modules\Improvement\Policies;

use App\Modules\Identity\Models\User;
use App\Modules\Improvement\Models\Finding;
use App\Modules\Improvement\Models\Recommendation;
use Illuminate\Support\Facades\Gate;

final class RecommendationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('recommendations.view');
    }

    public function view(User $user, Recommendation $rec): bool
    {
        if ($user->tenant_id !== $rec->tenant_id || ! $user->hasPermission('recommendations.view', $rec->organization_id)) {
            return false;
        }
        $finding = Finding::query()->find($rec->finding_id);
        if (! $finding || ! Gate::forUser($user)->check('view', $finding)) {
            return false;
        }

        return in_array($rec->status, Recommendation::PUBLISHED, true)
            || $user->hasPermission('recommendations.manage', $rec->organization_id)
            || $user->hasPermission('recommendations.approve', $rec->organization_id);
    }

    /** Recommendations follow an approved finding. */
    public function create(User $user, Finding $finding): bool
    {
        return $finding->status === 'approved' && $user->hasPermission('recommendations.manage', $finding->organization_id)
            && Gate::forUser($user)->check('view', $finding);
    }

    public function update(User $user, Recommendation $rec): bool
    {
        return $this->view($user, $rec) && in_array($rec->status, ['proposed', 'accepted'], true)
            && $user->hasPermission('recommendations.manage', $rec->organization_id);
    }

    /** Accept or reject an AI proposal: a person reviews every AI suggestion. */
    public function review(User $user, Recommendation $rec): bool
    {
        return $this->view($user, $rec) && $rec->status === 'proposed'
            && ($user->hasPermission('ai.review', $rec->organization_id) || $user->hasPermission('recommendations.manage', $rec->organization_id));
    }

    /** Approval: recommendations.approve, and not by whoever wrote or accepted it. */
    public function approve(User $user, Recommendation $rec): bool
    {
        return $this->view($user, $rec) && $rec->status === 'accepted'
            && $user->hasPermission('recommendations.approve', $rec->organization_id)
            && $rec->created_by !== $user->id && $rec->reviewed_by !== $user->id;
    }

    public function delete(User $user, Recommendation $rec): bool
    {
        return $this->update($user, $rec) && ! $rec->actions()->exists();
    }
}
