<?php

namespace App\Modules\Process\Policies;

use App\Modules\Identity\Models\User;
use App\Modules\Process\Models\ProcessNode;

/**
 * Customer process maps follow organization scope; the workspace library (organization_id
 * null) needs an unrestricted grant to change.
 */
final class ProcessNodePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('processes.view');
    }

    public function view(User $user, ProcessNode $node): bool
    {
        return $user->tenant_id === $node->tenant_id && $user->hasPermission('processes.view', $node->organization_id);
    }

    public function create(User $user, ?string $organizationId): bool
    {
        return $organizationId === null
            ? $user->hasPermission('processes.manage') && $user->organizationScope('processes.manage') === null
            : $user->hasPermission('processes.manage', $organizationId);
    }

    public function update(User $user, ProcessNode $node): bool
    {
        return $user->tenant_id === $node->tenant_id && $this->create($user, $node->organization_id);
    }

    public function delete(User $user, ProcessNode $node): bool
    {
        return $this->update($user, $node);
    }
}
