<?php

namespace App\Modules\Reporting\Jobs;

use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Engagement\Models\Project;
use App\Modules\Engagement\Models\Study;
use App\Modules\Files\Services\TenantStorage;
use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Services\Notifier;
use App\Modules\Reporting\Models\ReportRun;
use App\Modules\Reporting\Models\ReportTemplate;
use App\Modules\Reporting\Services\ReportBuilder;
use App\Support\Queue\TenantAware;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Generates one report run on the `reports` queue, under its tenant. */
final class GenerateReport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 2;

    public int $timeout = 600;

    public function __construct(public string $runId, public string $tenantId)
    {
        $this->onQueue('reports');
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [new TenantAware];
    }

    public function handle(ReportBuilder $builder, TenantStorage $storage, AuditLogger $audit, Notifier $notifier): void
    {
        $run = ReportRun::query()->find($this->runId);
        if (! $run || $run->status === 'done') {
            return;
        }
        $run->forceFill(['status' => 'running', 'started_at' => now(), 'error' => null])->save();

        try {
            $template = ReportTemplate::query()->findOrFail($run->report_template_id);
            $subject = $run->scope_type === 'study' ? Study::query()->findOrFail($run->scope_id) : Project::query()->findOrFail($run->scope_id);
            $out = $builder->render($run, $template, $subject);
            $file = $storage->storeContents($out['bytes'], $out['name'], 'report');
            $run->forceFill(['status' => 'done', 'file_id' => $file->id, 'data_snapshot_hash' => $out['hash'], 'ai_sections' => $out['ai_sections'], 'finished_at' => now()])->save();
            $audit->record('report.generated', $subject, null, ['run_id' => $run->id, 'template' => $template->code, 'format' => $run->format, 'bytes' => strlen($out['bytes'])],
                actor: $run->requested_by ? User::query()->find($run->requested_by) : null);

            if ($run->requested_by && ($u = User::query()->find($run->requested_by))) {
                $path = $run->scope_type === 'study' ? "/studies/{$run->scope_id}/reports" : "/projects/{$run->scope_id}/reports";
                $notifier->notify($u, 'report.ready', "{$template->name} is ready", strtoupper($run->format).' report generated.', $path, false);
            }
        } catch (Throwable $e) {
            Log::error('report generation failed', ['run' => $run->id, 'exception' => $e]);
            $run->forceFill(['status' => 'failed', 'error' => mb_strimwidth(self::reason($e), 0, 1000), 'finished_at' => now()])->save();
        }
    }

    /** A reason a person can act on; internals stay in the log. */
    private static function reason(Throwable $e): string
    {
        return $e instanceof \App\Support\Exceptions\DomainRuleViolation || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException
            ? ($e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException ? 'The study or project no longer exists.' : $e->getMessage())
            : 'The report could not be generated because of an internal error. Try again; if it fails again, contact support with this run id.';
    }
}
