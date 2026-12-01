<?php

namespace App\Modules\Platform\Console;

use App\Modules\Platform\Services\WorkspaceDeletion;
use Illuminate\Console\Command;

final class PurgeDeletedWorkspacesCommand extends Command
{
    protected $signature = 'opexos:purge-deleted-workspaces';

    protected $description = 'Permanently delete workspaces whose deletion waiting period has passed';

    public function handle(WorkspaceDeletion $deletion): int
    {
        $done = $deletion->purgeDue();
        foreach ($done as $d) {
            isset($d['error']) ? $this->error("{$d['slug']}: {$d['error']}") : $this->info("{$d['slug']}: {$d['rows']} rows and {$d['files']} files removed");
        }
        if (! $done) {
            $this->line('No workspace is due for deletion.');
        }

        return collect($done)->contains(fn ($d) => isset($d['error'])) ? self::FAILURE : self::SUCCESS;
    }
}
