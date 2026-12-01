<?php

namespace App\Modules\Intelligence\Console;

use App\Modules\Intelligence\Services\AiGateway;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

final class AiPauseCommand extends Command
{
    protected $signature = 'opexos:ai {action : pause|resume|status} {--reason= : Shown to platform administrators}';

    protected $description = 'Pause or resume AI assistance on the whole platform (e.g. during a provider outage)';

    public function handle(): int
    {
        return match ($this->argument('action')) {
            'pause' => $this->pause(),
            'resume' => $this->resume(),
            'status' => $this->status(),
            default => $this->invalid(),
        };
    }

    private function pause(): int
    {
        Cache::forever('platform:ai_paused', ['reason' => $this->option('reason') ?: 'Paused by an operator.', 'since' => now()->toIso8601String()]);
        $this->info('AI paused on the platform. Requests are refused with ai_paused; nothing else is affected.');

        return self::SUCCESS;
    }

    private function resume(): int
    {
        Cache::forget('platform:ai_paused');
        if (config('opexos.ai.paused')) {
            $this->warn('Still paused by AI_PAUSED=true in the environment.');
        }
        $this->info('AI resumed.');

        return self::SUCCESS;
    }

    private function status(): int
    {
        $p = AiGateway::paused();
        $this->line($p ? "Paused since {$p['since']}: {$p['reason']}" : 'AI is running.');

        return self::SUCCESS;
    }

    private function invalid(): int
    {
        $this->error('Use pause, resume or status.');

        return self::INVALID;
    }
}
