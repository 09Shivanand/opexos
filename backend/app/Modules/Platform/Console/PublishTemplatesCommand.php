<?php

namespace App\Modules\Platform\Console;

use App\Modules\Configuration\Services\TemplateRegistry;
use Illuminate\Console\Command;
use Throwable;

final class PublishTemplatesCommand extends Command
{
    protected $signature = 'opexos:publish-templates {--validate-only : Check the template files without publishing}';

    protected $description = 'Validate and publish the industry templates in resources/templates';

    public function handle(TemplateRegistry $registry): int
    {
        $failed = false;
        foreach ($registry->sources() as $src) {
            try {
                $definition = json_decode((string) file_get_contents($src['path']), true, 512, JSON_THROW_ON_ERROR);
                $errors = $registry->validate($definition);
                if ($errors) {
                    $failed = true;
                    $this->error("✗ {$src['code']}@{$src['version']}");
                    foreach ($errors as $e) {
                        $this->line("    {$e}");
                    }

                    continue;
                }
                if ($this->option('validate-only')) {
                    $this->info("✓ {$src['code']}@{$src['version']} is valid");

                    continue;
                }
                $this->info(($registry->publish($src['code'], $src['version']) ? '✓ published ' : '• already published ').$src['code'].'@'.$src['version']);
            } catch (Throwable $e) {
                $failed = true;
                $this->error("✗ {$src['code']}@{$src['version']}: {$e->getMessage()}");
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
