<?php

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Models\UserInvitation;
use App\Modules\Notifications\Services\Notifier;
use App\Support\Exceptions\DomainRuleViolation;
use App\Support\Http\AppUrl;
use App\Support\Settings\WorkspaceSettings;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Invites a person by e-mail; they choose their own password. Admins never handle passwords.
 */
final class InviteUser
{
    public function __construct(
        private readonly Notifier $notifier,
        private readonly WorkspaceSettings $settings,
        private readonly TenantContext $context,
    ) {}

    /**
     * @param  array{email: string, name?: string|null, job_title?: string|null}  $data
     * @param  list<array{role_id: string, organization_id?: string|null}>  $roles
     */
    public function handle(array $data, array $roles, User $inviter): UserInvitation
    {
        $email = mb_strtolower(trim($data['email']));
        $this->assertDomainAllowed($email);

        if (User::query()->whereRaw('lower(email) = ?', [$email])->exists()) {
            throw new DomainRuleViolation('A user with this email already exists in this workspace.', 'user_exists');
        }

        return DB::transaction(function () use ($data, $roles, $inviter, $email) {
            // Only one open invitation per address.
            UserInvitation::query()->whereRaw('lower(email) = ?', [$email])->whereNull('accepted_at')->whereNull('revoked_at')
                ->get()->each(fn (UserInvitation $i) => $i->update(['revoked_at' => now()]));

            $token = Str::random(48);
            $invitation = UserInvitation::create([
                'email' => $email,
                'name' => $data['name'] ?? null,
                'job_title' => $data['job_title'] ?? null,
                'roles' => array_values($roles),
                'token_hash' => hash('sha256', $token),
                'expires_at' => now()->addHours((int) config('opexos.auth.invitation_ttl_hours')),
                'invited_by' => $inviter->id,
            ]);

            $this->send($invitation, $token, $inviter);

            return $invitation;
        });
    }

    public function resend(UserInvitation $invitation, User $inviter): UserInvitation
    {
        if ($invitation->accepted_at !== null) {
            throw new DomainRuleViolation('This invitation was already accepted.', 'invitation_accepted');
        }

        $token = Str::random(48);
        $invitation->update([
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addHours((int) config('opexos.auth.invitation_ttl_hours')),
            'revoked_at' => null,
        ]);
        $this->send($invitation, $token, $inviter);

        return $invitation;
    }

    private function send(UserInvitation $invitation, string $token, User $inviter): void
    {
        $tenant = $this->context->tenant();
        $this->notifier->email(
            $invitation->email,
            $invitation->name,
            'You have been invited',
            [
                "{$inviter->name} invited you to the {$tenant->name} workspace on OpExOS.",
                'Choose your password to finish setting up your account. The link works once and expires in '.config('opexos.auth.invitation_ttl_hours').' hours.',
            ],
            'Accept invitation',
            AppUrl::to('/accept-invitation', $tenant, ['token' => $token]),
        );
    }

    public function assertDomainAllowed(string $email): void
    {
        $allowed = array_map('strtolower', $this->settings->security()['allowed_email_domains'] ?? []);
        if ($allowed === []) {
            return;
        }
        $domain = substr(strrchr($email, '@') ?: '', 1);
        if (! in_array($domain, $allowed, true)) {
            throw new DomainRuleViolation('This workspace only accepts e-mail addresses from: '.implode(', ', $allowed).'.', 'email_domain_not_allowed');
        }
    }
}
