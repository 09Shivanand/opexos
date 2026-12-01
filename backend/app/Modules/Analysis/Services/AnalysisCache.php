<?php

namespace App\Modules\Analysis\Services;

use App\Modules\Analysis\Jobs\RecomputeStudyAnalysis;
use App\Modules\Analysis\Models\MetricSnapshot;
use App\Modules\Engagement\Models\Study;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * Serves analysis from metric_snapshots. Unfiltered views are cached; filtered views are
 * computed on request (they read a subset). Observation changes mark the study's snapshots
 * stale at once and queue one recompute per study when the request or job finishes, so a
 * GET never waits for a long recompute: it returns the last result with `stale: true`.
 */
final class AnalysisCache
{
    /** Studies above this many valid observations are never computed inside a request. */
    public const INLINE_LIMIT = 20_000;

    /** @var array<string, string> study id => tenant id */
    private array $pending = [];

    public function __construct(private readonly StudyAnalysisService $service, private readonly TenantContext $tenant) {}

    /** Default views, computed together by the recompute job. */
    public static function defaultScopes(Study $study): array
    {
        $kinds = [];
        foreach ($study->methodology()->analyses() as $a) {
            array_push($kinds, ...($a === 'comparison' ? ['comparison:operator', 'comparison:shift', 'comparison:batch'] : [$a]));
        }

        return $kinds;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  array<string, mixed>  $options
     * @return array{data: array<string, mixed>|null, stale: bool, computed_at: string|null, status: string}
     */
    public function get(Study $study, string $kind, array $filters = [], array $options = []): array
    {
        $scope = $this->scopeKey($kind, $options);
        $cacheable = $filters === [] && in_array($scope, self::defaultScopes($study), true);

        if (! $cacheable) {
            $data = $this->service->analyse(new StudyDataset($study, $filters), $kind, $options);

            return ['data' => $data, 'stale' => false, 'computed_at' => now()->toIso8601String(), 'status' => 'live'];
        }

        $snap = MetricSnapshot::query()->where('study_id', $study->id)->where('scope_key', $scope)->first();
        if ($snap && ! $snap->stale) {
            return ['data' => $snap->metric, 'stale' => false, 'computed_at' => $snap->computed_at->toIso8601String(), 'status' => 'cached'];
        }

        $size = DB::table('observations')->where('study_id', $study->id)->where('status', 'submitted')->count();
        if ($size <= self::INLINE_LIMIT) {
            $this->recompute($study);
            $snap = MetricSnapshot::query()->where('study_id', $study->id)->where('scope_key', $scope)->first();

            return ['data' => $snap?->metric, 'stale' => false, 'computed_at' => $snap?->computed_at->toIso8601String(), 'status' => 'computed'];
        }

        $this->queue($study->id, $study->tenant_id);

        return ['data' => $snap?->metric, 'stale' => true, 'computed_at' => $snap?->computed_at->toIso8601String(), 'status' => $snap ? 'stale' : 'computing'];
    }

    /** Recompute every default view of a study and store it. Returns the input hash. */
    public function recompute(Study $study): string
    {
        $data = new StudyDataset($study);
        $now = now();
        $rows = [];
        foreach (self::defaultScopes($study) as $scope) {
            [$kind, $opt] = array_pad(explode(':', $scope, 2), 2, null);
            $options = $kind === 'comparison' ? ['dimension' => $opt] : [];
            $rows[] = [
                'id' => (string) \Illuminate\Support\Str::uuid7(),
                'tenant_id' => $study->tenant_id,
                'study_id' => $study->id,
                'scope_key' => $scope,
                'metric' => json_encode($this->service->analyse($data, $kind, $options), JSON_PRESERVE_ZERO_FRACTION),
                'input_hash' => $data->inputHash,
                'stale' => false,
                'computed_at' => $now,
            ];
        }
        DB::table('metric_snapshots')->upsert($rows, ['study_id', 'scope_key'], ['metric', 'input_hash', 'stale', 'computed_at']);

        return $data->inputHash;
    }

    /** Raw data changed: mark stale now, recompute once when the request or job ends. */
    public function touch(string $studyId, ?string $tenantId = null): void
    {
        // Already marked stale in this request/job: a batch of 200 observations needs one update, not 400.
        if (isset($this->pending[$studyId])) {
            return;
        }
        DB::table('metric_snapshots')->where('study_id', $studyId)->where('stale', false)->update(['stale' => true]);
        $this->queue($studyId, $tenantId ?? $this->tenant->id());
    }

    public function flush(): void
    {
        $pending = $this->pending;
        $this->pending = [];
        foreach ($pending as $studyId => $tenantId) {
            if ($tenantId) {
                RecomputeStudyAnalysis::dispatch($studyId, $tenantId);
            }
        }
    }

    public function hasPending(): bool
    {
        return $this->pending !== [];
    }

    private function queue(string $studyId, ?string $tenantId): void
    {
        // Flushed by AnalysisServiceProvider when the request, command or job finishes.
        $this->pending[$studyId] = (string) $tenantId;
    }

    private function scopeKey(string $kind, array $options): string
    {
        if ($kind === 'comparison') {
            return 'comparison:'.($options['dimension'] ?? 'operator');
        }
        if ($kind === 'time' && (! empty($options['group_by']) || ($options['include_outliers'] ?? true) === false)) {
            return 'time:custom';
        }

        return $kind;
    }
}
