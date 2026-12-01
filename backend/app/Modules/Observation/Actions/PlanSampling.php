<?php

namespace App\Modules\Observation\Actions;

use App\Modules\Engagement\Models\Study;
use App\Modules\Observation\Models\SamplingPlan;
use App\Modules\Observation\Models\SamplingSlot;
use App\Support\Exceptions\DomainRuleViolation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Work-sampling schedule. Randomised plans use stratified random sampling: one moment drawn
 * uniformly inside each interval, from a stored seed so the schedule is reproducible.
 */
final class PlanSampling
{
    public const MAX_SLOTS = 2000;

    public function handle(Study $study, CarbonImmutable $start, CarbonImmutable $end, int $interval, bool $randomised, ?string $schemeId, string $userId): SamplingPlan
    {
        if ($study->method !== 'work_sampling') {
            throw new DomainRuleViolation('Sampling plans are for work-sampling studies.', 'not_work_sampling');
        }
        $count = intdiv($end->getTimestamp() - $start->getTimestamp(), $interval);
        if ($count < 1) {
            throw new DomainRuleViolation('The window is shorter than one sampling interval.', 'window_too_short');
        }
        if ($count > self::MAX_SLOTS) {
            throw new DomainRuleViolation('That plan would create more than '.self::MAX_SLOTS.' observations. Use a shorter window or a longer interval.', 'too_many_slots');
        }

        return DB::transaction(function () use ($study, $start, $end, $interval, $randomised, $schemeId, $userId, $count) {
            $seed = random_int(1, PHP_INT_MAX >> 1);
            $plan = SamplingPlan::create([
                'study_id' => $study->id, 'interval_seconds' => $interval, 'randomised' => $randomised, 'seed' => $seed,
                'window_start' => $start, 'window_end' => $end, 'categories_scheme_id' => $schemeId, 'created_by' => $userId,
            ]);

            // A local generator: reproducible from the stored seed, and it leaves PHP's global RNG alone.
            $rng = new \Random\Randomizer(new \Random\Engine\Mt19937($seed));
            $rows = [];
            for ($i = 0; $i < $count; $i++) {
                $offset = $i * $interval + ($randomised ? $rng->getInt(0, $interval - 1) : 0);
                $rows[] = [
                    'id' => (string) \Illuminate\Support\Str::uuid7(),
                    'tenant_id' => $study->tenant_id,
                    'plan_id' => $plan->id,
                    'planned_at' => $start->addSeconds($offset),
                    'status' => 'due',
                ];
            }
            foreach (array_chunk($rows, 500) as $chunk) {
                SamplingSlot::query()->insert($chunk);
            }

            return $plan;
        });
    }

    /** Slots more than one interval overdue are marked missed. */
    public static function markMissed(SamplingPlan $plan): void
    {
        SamplingSlot::query()->where('plan_id', $plan->id)->where('status', 'due')->whereNull('observation_id')
            ->where('planned_at', '<', now()->subSeconds($plan->interval_seconds))->update(['status' => 'missed']);
    }
}
