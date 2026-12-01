<?php

namespace App\Modules\Intelligence\Services;

use App\Modules\Identity\Models\User;
use App\Modules\Intelligence\Capabilities\Capability;
use App\Modules\Intelligence\Contracts\AiProvider;
use App\Modules\Intelligence\Jobs\RunAiCapability;
use App\Modules\Intelligence\Models\AiInteraction;
use App\Modules\Intelligence\Providers\AnthropicProvider;
use App\Modules\Intelligence\Providers\FakeAiProvider;
use App\Modules\Intelligence\Providers\OpenAiCompatibleProvider;
use App\Modules\Intelligence\Support\AiProviderException;
use App\Modules\Intelligence\Support\AiRejected;
use App\Modules\Intelligence\Support\AiRequest;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Json\SchemaValidator;
use App\Support\Settings\WorkspaceSettings;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/**
 * The only way AI is called. It enforces the workspace switch, allowed capabilities, the
 * monthly token budget and a rate limit; runs the call on the `ai` queue; validates the
 * output against the prompt's schema, its references and the grounding rule; and records
 * every call in ai_interactions whatever the outcome.
 */
final class AiGateway
{
    public const CAPABILITIES = [
        'classification' => \App\Modules\Intelligence\Capabilities\ClassificationSuggestions::class,
        'patterns' => \App\Modules\Intelligence\Capabilities\PatternExplanations::class,
        'findings' => \App\Modules\Intelligence\Capabilities\FindingDrafts::class,
        'recommendations' => \App\Modules\Intelligence\Capabilities\RecommendationSuggestions::class,
        'report_drafting' => \App\Modules\Intelligence\Capabilities\NarrativeDrafts::class,
    ];

    public function __construct(
        private readonly WorkspaceSettings $settings,
        private readonly TenantContext $tenant,
        private readonly PromptRegistry $prompts,
        private readonly GroundingValidator $grounding,
        private readonly UntrustedTextScreen $screen,
    ) {}

    public static function provider(Tenant $tenant): AiProvider
    {
        $c = config('opexos.ai');
        // Demo workspaces always use the offline provider, whatever the deployment uses.
        if ($tenant->is_demo || $c['provider'] === 'fake') {
            return new FakeAiProvider;
        }

        return match ($c['provider']) {
            'anthropic' => new AnthropicProvider($c['model'], $c['api_key'], $c['base_url'], $c['timeout_seconds'], $c['max_retries']),
            'openai' => new OpenAiCompatibleProvider($c['model'], $c['api_key'], $c['base_url'], $c['timeout_seconds'], $c['max_retries']),
            default => throw new \RuntimeException("Unknown AI provider {$c['provider']}"),
        };
    }

    /**
     * Platform-wide pause (provider outage, incident): set by `opexos:ai pause` or from the
     * platform status page, or AI_PAUSED=true. AI requests are refused; everything else works.
     *
     * @return array{reason: string|null, since: string|null}|null
     */
    public static function paused(): ?array
    {
        if (config('opexos.ai.paused')) {
            return ['reason' => 'Paused by configuration (AI_PAUSED).', 'since' => null];
        }

        return \Illuminate\Support\Facades\Cache::get('platform:ai_paused');
    }

    /** @return array{enabled: bool, capabilities: list<string>, monthly_token_budget: int, used_this_month: int, provider: string, model: string, entitled: bool} */
    public function status(): array
    {
        $tenant = $this->tenant->tenant();
        $s = $this->settings->ai($tenant);
        $p = self::provider($tenant);

        return [
            'enabled' => (bool) $s['enabled'] && self::entitled($tenant),
            'paused' => self::paused() !== null,
            'entitled' => self::entitled($tenant),
            'capabilities' => array_values($s['capabilities']),
            'monthly_token_budget' => (int) $s['monthly_token_budget'],
            'used_this_month' => $this->usedThisMonth(),
            'provider' => $p->name(),
            'model' => $p->model(),
            'data_residency_note' => config('opexos.ai.data_residency_note'),
        ];
    }

    public static function entitled(Tenant $tenant): bool
    {
        return (bool) (($tenant->settings ?? [])['entitlements']['ai'] ?? true);
    }

    /** Check the switch, capability, budget and rate; create the queued interaction; run it. */
    public function request(string $capability, Model $subject, User $user, array $params = []): AiInteraction
    {
        $tenant = $this->tenant->tenant();
        $s = $this->settings->ai($tenant);
        if (! $s['enabled'] || ! self::entitled($tenant)) {
            throw new AiRejected('AI assistance is switched off for this workspace.', 'ai_disabled', 403);
        }
        if (self::paused()) {
            throw new AiRejected('AI assistance is paused for maintenance. Everything else works as usual; try AI again later.', 'ai_paused', 503);
        }
        if (! in_array($capability, $s['capabilities'], true)) {
            throw new AiRejected('This AI capability is not enabled for this workspace.', 'ai_disabled', 403);
        }
        if ($this->usedThisMonth() >= (int) $s['monthly_token_budget']) {
            throw new AiRejected('The workspace has used its AI budget for this month.', 'ai_budget_exceeded', 429);
        }
        $key = 'ai:'.$tenant->id;
        if (RateLimiter::tooManyAttempts($key, (int) config('opexos.ai.requests_per_minute'))) {
            throw new AiRejected('Too many AI requests. Try again in a minute.', 'ai_rate_limited', 429);
        }
        RateLimiter::hit($key, 60);

        $provider = self::provider($tenant);
        $prompt = $this->prompts->get($capability);
        $interaction = AiInteraction::create([
            'user_id' => $user->id, 'capability' => $capability,
            'subject_type' => $subject->getMorphClass(), 'subject_id' => $subject->getKey(),
            'provider' => $provider->name(), 'model' => $provider->model(), 'prompt_version' => $prompt['version'],
            'context_refs' => [], 'input_hash' => str_repeat('0', 64), 'output' => ['params' => $params], 'status' => 'queued',
        ]);
        RunAiCapability::dispatch($interaction->id, $tenant->id);

        return $interaction->fresh();
    }

    /** Executed by the job: context → provider → checks → suggestions. */
    public function execute(AiInteraction $interaction, Model $subject, ?User $user): void
    {
        /** @var Capability $cap */
        $cap = app(self::CAPABILITIES[$interaction->capability]);
        $params = $interaction->output['params'] ?? [];
        $started = microtime(true);
        $provider = self::provider($this->tenant->tenant());
        $prompt = $this->prompts->get($interaction->capability, $interaction->prompt_version);

        $screened = [];
        $finish = function (string $status, ?array $output, int $in = 0, int $out = 0, ?string $failure = null, array $context = []) use ($interaction, $started, $params, &$screened) {
            $c = config('opexos.ai');
            $interaction->forceFill([
                'status' => $status,
                'output' => ['params' => $params] + ($screened ? ['screened' => $screened] : []) + ($output ?? []),
                'context_refs' => self::refs($context),
                'input_hash' => hash('sha256', json_encode($context)),
                'tokens_in' => $in, 'tokens_out' => $out,
                'latency_ms' => (int) round((microtime(true) - $started) * 1000),
                'cost_estimate' => round(($in * $c['price_in_per_mtok'] + $out * $c['price_out_per_mtok']) / 1_000_000, 4),
                'failure' => $failure ? mb_strimwidth($failure, 0, 1000) : null,
            ])->save();
        };

        try {
            // Text people typed is cleaned, and anything addressed to an AI is withheld.
            ['context' => $context, 'screened' => $screened] = $this->screen->screen($cap->context($subject, $params));
        } catch (Throwable $e) {
            Log::error('ai context failed', ['interaction' => $interaction->id, 'exception' => $e]);
            $finish('failed', null, 0, 0, 'The context for this request could not be built.');

            return;
        }

        try {
            $res = $provider->complete(new AiRequest($interaction->capability, $prompt['version'], $prompt['system'], $prompt['instructions'], $context, $prompt['schema'], (int) config('opexos.ai.max_output_tokens')));
        } catch (AiProviderException $e) {
            $finish('failed', null, 0, 0, $e->getMessage(), $context);

            return;
        }

        if ($res->output === null) {
            $finish('rejected_schema', ['raw' => mb_strimwidth($res->raw, 0, 4000)], $res->tokensIn, $res->tokensOut, 'The reply was not JSON.', $context);

            return;
        }
        $errors = [...(new SchemaValidator($prompt['schema']))->validate($res->output), ...$cap->check($res->output, $context)];
        if ($errors) {
            $finish('rejected_schema', ['result' => $res->output], $res->tokensIn, $res->tokensOut, implode(' ', array_slice($errors, 0, 5)), $context);

            return;
        }
        if ($unsafe = UntrustedTextScreen::unsafeOutput($res->output)) {
            $finish('rejected_policy', ['result' => $res->output], $res->tokensIn, $res->tokensOut, 'The answer contained links, addresses or markup, which no capability produces — '.implode(' | ', array_slice($unsafe, 0, 3)), $context);

            return;
        }
        $ungrounded = $this->grounding->ungrounded($res->output, $context);
        if ($ungrounded) {
            $finish('rejected_grounding', ['result' => $res->output], $res->tokensIn, $res->tokensOut, 'Numbers not found in the data: '.implode(', ', array_slice($ungrounded, 0, 10)).'.', $context);

            return;
        }

        if (self::regulated($context) && ($verdicts = app(RegulatedLanguageGuard::class)->violations($res->output))) {
            $finish('rejected_policy', ['result' => $res->output], $res->tokensIn, $res->tokensOut, 'Regulated industry: the answer stated a safety, compliance or quality verdict instead of a potential observation for review — '.implode(' | ', array_slice($verdicts, 0, 3)), $context);

            return;
        }

        $applied = $cap->apply($interaction, $subject, $res->output, $context, $user);
        $finish('succeeded', ['result' => $res->output, 'applied' => $applied], $res->tokensIn, $res->tokensOut, null, $context);
    }

    /** Whether the context comes from a regulated industry profile (anywhere in the context). */
    private static function regulated(array $context): bool
    {
        $found = false;
        array_walk_recursive($context, function ($v, $k) use (&$found) {
            $found = $found || ($k === 'regulated' && $v === true);
        });

        return $found;
    }

    public function usedThisMonth(): int
    {
        return (int) AiInteraction::query()->where('created_at', '>=', now()->startOfMonth())->selectRaw('coalesce(sum(tokens_in + tokens_out), 0) t')->value('t');
    }

    /** @return list<string> */
    private static function refs(array $context): array
    {
        $out = [];
        array_walk_recursive($context, function ($v, $k) use (&$out) {
            if ($k === 'ref' && is_string($v)) {
                $out[] = $v;
            }
        });

        return array_values(array_unique($out));
    }
}
