<?php

namespace App\Modules\Tenancy\Console;

use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Services\RetentionService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Console\Command;
use Throwable;

final class ApplyRetentionCommand extends Command
{
    protected $signature = 'opexos:apply-retention {--workspace= : One workspace slug (default: all)}';

    protected $description = 'Apply each workspace\'s data retention settings';

    public function handle(RetentionService $retention, TenantContext $context): int
    {
        $tenants = $context->runAsPlatform(fn () => Tenant::query()
            ->when($this->option('workspace'), fn ($q, $slug) => $q->where('slug', $slug))->orderBy('slug')->get());
        $failed = 0;
        foreach ($tenants as $tenant) {
            try {
                $done = $retention->apply($tenant);
                $this->line(sprintf('%-24s %s', $tenant->slug, $done ? json_encode($done) : 'nothing due'));
            } catch (Throwable $e) {
                $failed++;
                report($e);
                $this->error("{$tenant->slug}: {$e->getMessage()}");
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
