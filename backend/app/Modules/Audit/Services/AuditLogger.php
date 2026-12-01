<?php

namespace App\Modules\Audit\Services;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Writes audit records. Runs inside the caller's transaction so an audited change and its
 * audit record commit (or roll back) together.
 */
final class AuditLogger
{
    private ?User $actorOverride = null;

    public function __construct(private readonly Request $request) {}

    /**
     * @param  array<string, mixed>|null  $old
     * @param  array<string, mixed>|null  $new
     * @param  array<string, mixed>  $metadata
     */
    public function record(
        string $event,
        ?Model $subject = null,
        ?array $old = null,
        ?array $new = null,
        array $metadata = [],
        ?User $actor = null,
    ): AuditLog {
        $actor ??= $this->actorOverride ?? $this->currentUser();

        $log = new AuditLog([
            'event' => $event,
            'actor_id' => $actor?->getKey(),
            'actor_name' => $actor?->name,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'subject_label' => $subject && method_exists($subject, 'auditLabel') ? Str::limit((string) $subject->auditLabel(), 250) : null,
            'old_values' => $old ?: null,
            'new_values' => $new ?: null,
            'metadata' => $metadata ?: null,
            'ip_address' => $this->request->ip(),
            'user_agent' => Str::limit((string) $this->request->userAgent(), 500, ''),
            'request_id' => $this->request->attributes->get('request_id'),
        ]);
        $log->save();

        return $log;
    }

    /** Attribute actions to a known user when there is no authenticated request (login, CLI). */
    public function actingAs(?User $user): self
    {
        $this->actorOverride = $user;

        return $this;
    }

    private function currentUser(): ?User
    {
        $user = $this->request->user();

        return $user instanceof User ? $user : null;
    }
}
