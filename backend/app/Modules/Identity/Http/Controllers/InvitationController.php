<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Identity\Actions\InviteUser;
use App\Modules\Identity\Models\UserInvitation;
use App\Support\Http\ApiResponse;
use App\Support\Tenancy\TenantRule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class InvitationController
{
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission('users.view'), 403);
        $items = UserInvitation::query()->with('inviter:id,name')
            ->whereNull('accepted_at')->orderByDesc('created_at')->limit(200)->get()
            ->map(fn (UserInvitation $i) => $this->present($i));

        return ApiResponse::ok($items);
    }

    public function store(Request $request, InviteUser $invite): JsonResponse
    {
        abort_unless($request->user()->hasPermission('users.manage'), 403);
        $data = $request->validate([
            'email' => ['required', 'email:rfc', 'max:254'],
            'name' => ['nullable', 'string', 'max:160'],
            'job_title' => ['nullable', 'string', 'max:120'],
            'roles' => ['sometimes', 'array', 'max:20'],
            'roles.*.role_id' => ['required', 'uuid', TenantRule::exists('roles')],
            'roles.*.organization_id' => ['nullable', 'uuid', TenantRule::exists('organizations')],
        ]);
        if (! empty($data['roles'])) {
            abort_unless($request->user()->hasPermission('roles.assign'), 403, 'You may not assign roles.');
        }

        $invitation = $invite->handle($data, $data['roles'] ?? [], $request->user());

        return ApiResponse::created($this->present($invitation->load('inviter:id,name')), "Invitation sent to {$invitation->email}.");
    }

    public function resend(Request $request, InviteUser $invite, UserInvitation $invitation): JsonResponse
    {
        abort_unless($request->user()->hasPermission('users.manage'), 403);

        return ApiResponse::ok($this->present($invite->resend($invitation, $request->user())->load('inviter:id,name')), 'Invitation sent again.');
    }

    public function destroy(Request $request, UserInvitation $invitation): JsonResponse
    {
        abort_unless($request->user()->hasPermission('users.manage'), 403);
        $invitation->update(['revoked_at' => $invitation->revoked_at ?? now()]);

        return ApiResponse::noContent('Invitation revoked.');
    }

    /** @return array<string, mixed> */
    private function present(UserInvitation $i): array
    {
        return [
            'id' => $i->id,
            'email' => $i->email,
            'name' => $i->name,
            'job_title' => $i->job_title,
            'roles' => $i->roles,
            'status' => $i->status(),
            'invited_by' => $i->inviter?->name,
            'expires_at' => $i->expires_at->toIso8601String(),
            'created_at' => $i->created_at?->toIso8601String(),
        ];
    }
}
