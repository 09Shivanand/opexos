<?php

namespace App\Modules\Notifications\Services;

use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Mail\WorkspaceMail;
use App\Modules\Notifications\Models\UserNotification;
use App\Support\Http\AppUrl;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Mail;

/**
 * In-app notification + optional branded e-mail.
 */
final class Notifier
{
    public function __construct(private readonly TenantContext $context) {}

    public function notify(User $user, string $type, string $title, ?string $body = null, ?string $link = null, bool $email = true): UserNotification
    {
        $notification = UserNotification::create([
            'user_id' => $user->id,
            'type' => $type,
            'title' => $title,
            'body' => $body,
            'link' => $link,
        ]);

        if ($email && $user->isActive()) {
            $this->email($user->email, $user->name, $title, array_filter([$body]), $link ? 'Open in OpExOS' : null, $link ? AppUrl::to($link, $this->context->tenant()) : null);
        }

        return $notification;
    }

    /** @param list<string> $lines */
    public function email(string $to, ?string $name, string $subject, array $lines, ?string $actionText = null, ?string $actionUrl = null): void
    {
        $tenant = $this->context->tenant();
        $branding = $tenant?->branding ?? [];

        Mail::to($to)->queue(new WorkspaceMail(
            workspaceName: $branding['company_name'] ?? $tenant?->name ?? 'OpExOS',
            subjectLine: $subject,
            greeting: $name ? "Hello {$name}," : 'Hello,',
            lines: $lines,
            actionText: $actionText,
            actionUrl: $actionUrl,
            accent: $branding['primary_color'] ?? '#1D4ED8',
        ));
    }
}
