<?php

namespace App\Modules\Improvement\Policies;

use App\Modules\Identity\Models\User;
use App\Modules\Improvement\Models\Action;
use App\Modules\Improvement\Models\Recommendation;

final class ActionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('actions.view') || $user->hasPermission('actions.update_own');
    }

    public function view(User $user, Action $action): bool
    {
        return $user->tenant_id === $action->tenant_id
            && ($user->hasPermission('actions.view', $action->organization_id) || $action->owner_id === $user->id);
    }

    /** Actions implement approved recommendations. */
    public function create(User $user, Recommendation $rec): bool
    {
        return $rec->status === 'approved' && $user->hasPermission('actions.manage', $rec->organization_id);
    }

    public function update(User $user, Action $action): bool
    {
        return $this->view($user, $action) && ! in_array($action->status, ['validated', 'closed'], true)
            && $user->hasPermission('actions.manage', $action->organization_id);
    }

    /** Status changes: managers, or the owner with actions.update_own (not verification). */
    public function transition(User $user, Action $action): bool
    {
        if (! $this->view($user, $action) || in_array($action->status, ['validated', 'closed'], true)) {
            return false;
        }

        return $user->hasPermission('actions.manage', $action->organization_id)
            || ($action->owner_id === $user->id && $user->hasPermission('actions.update_own', $action->organization_id));
    }

    public function verify(User $user, Action $action): bool
    {
        return $this->view($user, $action) && $action->status === 'completed' && $user->hasPermission('benefits.verify', $action->organization_id);
    }

    public function close(User $user, Action $action): bool
    {
        return $this->view($user, $action) && $action->status === 'validated' && $user->hasPermission('actions.manage', $action->organization_id);
    }

    /** Comments and evidence: anyone who can see the action and either manages or owns it. */
    public function comment(User $user, Action $action): bool
    {
        return $this->view($user, $action) && ($user->hasPermission('actions.manage', $action->organization_id)
            || ($action->owner_id === $user->id && $user->hasPermission('actions.update_own', $action->organization_id)));
    }

    public function delete(User $user, Action $action): bool
    {
        return $this->update($user, $action) && $action->status === 'open';
    }
}
