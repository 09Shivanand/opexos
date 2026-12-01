<?php

namespace App\Modules\Analysis;

use App\Modules\Analysis\Services\AnalysisCache;
use App\Modules\Engagement\Models\Study;
use App\Modules\Observation\Models\Observation;
use App\Modules\Observation\Models\ObservationClassification;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/**
 * Keeps cached analysis honest: any change to submitted data marks the study stale and
 * queues one recompute when the current request, command or job ends.
 */
final class AnalysisServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(AnalysisCache::class);
    }

    public function boot(): void
    {
        $touch = fn (string $studyId, ?string $tenantId) => $this->app->make(AnalysisCache::class)->touch($studyId, $tenantId);

        Observation::saved(function (Observation $o) use ($touch) {
            if ($o->status !== 'draft' || $o->wasChanged('status')) {
                $touch($o->study_id, $o->tenant_id);
            }
        });
        ObservationClassification::saved(function (ObservationClassification $c) use ($touch) {
            if ($c->source === 'ai') {
                return; // AI suggestions never count until a person accepts them
            }
            $obs = $c->relationLoaded('observation') ? $c->getRelation('observation')
                : DB::table('observations')->where('id', $c->observation_id)->first(['study_id', 'status']);
            if ($obs && $obs->status === 'submitted') {
                $touch($obs->study_id, $c->tenant_id);
            }
        });
        Study::updated(function (Study $s) use ($touch) {
            if ($s->wasChanged('settings') || $s->wasChanged('process_node_id')) {
                $touch($s->id, $s->tenant_id);
            }
        });

        $flush = function () {
            if ($this->app->resolved(AnalysisCache::class)) {
                $this->app->make(AnalysisCache::class)->flush();
            }
        };
        $this->app->terminating($flush);
        Event::listen(JobProcessed::class, $flush);
    }
}
