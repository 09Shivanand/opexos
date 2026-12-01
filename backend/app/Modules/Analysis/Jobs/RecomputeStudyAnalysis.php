<?php

namespace App\Modules\Analysis\Jobs;

use App\Modules\Analysis\Services\AnalysisCache;
use App\Modules\Engagement\Models\Study;
use App\Support\Queue\TenantAware;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Recomputes a study's cached analysis on the `aggregation` queue, under its tenant. */
final class RecomputeStudyAnalysis implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 300;

    public int $uniqueFor = 600;

    public function __construct(public string $studyId, public string $tenantId)
    {
        $this->onQueue('aggregation');
    }

    public function uniqueId(): string
    {
        return $this->studyId;
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [new TenantAware];
    }

    public function handle(AnalysisCache $cache): void
    {
        $study = Study::query()->find($this->studyId);
        if ($study) {
            $cache->recompute($study);
            event(new \App\Modules\Analysis\Events\StudyAnalysisUpdated($study->id, $this->tenantId));
        }
    }
}
