<?php

namespace App\Modules\Intelligence\Jobs;

use App\Modules\Identity\Models\User;
use App\Modules\Intelligence\Models\AiInteraction;
use App\Modules\Intelligence\Services\AiGateway;
use App\Support\Queue\TenantAware;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Runs one queued AI interaction on the `ai` queue, under its tenant. */
final class RunAiCapability implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    public function __construct(public string $interactionId, public string $tenantId)
    {
        $this->onQueue('ai');
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [new TenantAware];
    }

    public function handle(AiGateway $gateway): void
    {
        $i = AiInteraction::query()->find($this->interactionId);
        if (! $i || $i->status !== 'queued') {
            return;
        }
        $class = Relation::getMorphedModel($i->subject_type);
        $subject = $class ? $class::query()->find($i->subject_id) : null;
        if (! $subject) {
            $i->forceFill(['status' => 'failed', 'failure' => 'The subject no longer exists.'])->save();

            return;
        }
        $gateway->execute($i, $subject, $i->user_id ? User::query()->find($i->user_id) : null);
    }

    public function failed(\Throwable $e): void
    {
        // Leave a truthful record even when the worker dies mid-call.
        $context = app(\App\Support\Tenancy\TenantContext::class);
        $tenant = $context->runAsPlatform(fn () => \App\Modules\Tenancy\Models\Tenant::query()->find($this->tenantId));
        if (! $tenant) {
            return;
        }
        $context->runAs($tenant, function () {
            AiInteraction::query()->whereKey($this->interactionId)->where('status', 'queued')->update(['status' => 'failed', 'failure' => 'The AI job did not finish.']);
        });
    }
}
