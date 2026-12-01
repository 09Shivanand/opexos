<?php

namespace App\Modules\Operations\Jobs;

use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Files\Services\TenantStorage;
use App\Modules\Operations\Models\DataImport;
use App\Modules\Operations\Services\CsvImporter;
use App\Support\Queue\CarriesTenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;

/**
 * Validates (dry run) or commits a CSV import. Runs on the "imports" queue under the
 * tenant it was dispatched for.
 */
final class ProcessDataImport implements ShouldQueue
{
    use CarriesTenant, Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public function __construct(public string $importId, public bool $commit)
    {
        $this->captureTenant();
        $this->onQueue('imports');
    }

    public function handle(CsvImporter $importer, TenantStorage $storage, AuditLogger $audit): void
    {
        $import = DataImport::query()->with('file')->findOrFail($this->importId);
        $import->update(['status' => $this->commit ? 'committing' : 'validating']);

        try {
            $parsed = $importer->parse($import, $storage->contents($import->file));

            if (! $this->commit) {
                $plan = $importer->plan($import, $parsed['rows']);
                $import->update([
                    'status' => 'validated',
                    'rows_total' => $parsed['total'],
                    'rows_valid' => count($parsed['rows']),
                    'rows_created' => $plan['created'],
                    'rows_updated' => $plan['updated'],
                    'errors' => array_slice($parsed['errors'], 0, 1000),
                    'preview' => $plan['preview'],
                ]);

                return;
            }

            $result = $importer->commit($import, $parsed['rows']);
            $import->update([
                'status' => 'completed',
                'rows_created' => $result['created'],
                'rows_updated' => $result['updated'],
                'committed_at' => now(),
            ]);
            $audit->actingAs(null)->record('import.committed', null, null, ['entity' => $import->entity, ...$result], ['import_id' => $import->id]);
        } catch (Throwable $e) {
            report($e);
            $import->update(['status' => 'failed', 'failure' => 'The import could not be processed. Check the file format and try again.']);
        }
    }
}
