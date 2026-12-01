<?php

namespace App\Modules\Improvement;

use App\Modules\Analysis\Events\StudyAnalysisUpdated;
use App\Modules\Improvement\Models\Action;
use App\Modules\Improvement\Models\Finding;
use App\Modules\Improvement\Models\Recommendation;
use App\Modules\Improvement\Policies\ActionPolicy;
use App\Modules\Improvement\Policies\FindingPolicy;
use App\Modules\Improvement\Policies\RecommendationPolicy;
use App\Modules\Kpi\Listeners\RecomputeKpis;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

/** KPIs and the improvement loop (findings → recommendations → actions → benefits). */
final class ImprovementServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::policy(Finding::class, FindingPolicy::class);
        Gate::policy(Recommendation::class, RecommendationPolicy::class);
        Gate::policy(Action::class, ActionPolicy::class);

        Event::listen(StudyAnalysisUpdated::class, RecomputeKpis::class);
    }
}
