<?php

namespace App\Modules\Analysis\Calculations;

/**
 * The time-study chain, with every intermediate value and the inputs used:
 *
 *   observed time → rating → normal time → allowance → standard time
 *
 * Rating methods: none (normal = observed), per_observation (each capture's own rating,
 * missing ratings count as 100 and are reported), study_level (one rating for every row).
 * Allowance methods: percent (normal × (1 + a/100)), fixed_seconds (normal + a), none.
 */
final class StandardTime
{
    /** @param list<array{duration_ms: int, rating: int|null}> $observations */
    public static function compute(array $observations, bool $ratingEnabled, float $allowancePercent): array
    {
        return self::computeWith($observations, $ratingEnabled ? 'per_observation' : 'none', 100, 'percent', $allowancePercent);
    }

    /**
     * @param  list<array{duration_ms: int, rating: int|null}>  $observations
     * @return array<string, mixed>
     */
    public static function computeWith(array $observations, string $ratingMethod, int $studyRating, string $allowanceMethod, float $allowance): array
    {
        $n = count($observations);
        $base = [
            'n' => $n, 'rating_method' => $ratingMethod, 'rating_enabled' => $ratingMethod !== 'none',
            'allowance_method' => $allowanceMethod, 'allowance_percent' => $allowanceMethod === 'percent' ? $allowance : null,
            'allowance_seconds' => $allowanceMethod === 'fixed_seconds' ? $allowance : null,
        ];
        if ($n === 0) {
            return $base + ['observed_ms' => null, 'average_rating' => null, 'rated_count' => 0, 'normal_ms' => null, 'allowance_ms' => null, 'standard_ms' => null];
        }

        $observed = array_sum(array_column($observations, 'duration_ms')) / $n;
        $rated = array_filter($observations, fn ($o) => $o['rating'] !== null);
        [$normal, $avgRating, $ratedCount] = match ($ratingMethod) {
            'per_observation' => [
                array_sum(array_map(fn ($o) => $o['duration_ms'] * (($o['rating'] ?? 100) / 100), $observations)) / $n,
                $rated ? array_sum(array_column($rated, 'rating')) / count($rated) : null,
                count($rated),
            ],
            'study_level' => [$observed * $studyRating / 100, (float) $studyRating, $n],
            default => [$observed, null, 0],
        };
        $allowanceMs = match ($allowanceMethod) {
            'percent' => $normal * $allowance / 100,
            'fixed_seconds' => $allowance * 1000,
            default => 0.0,
        };

        return $base + [
            'observed_ms' => $observed,
            'rated_count' => $ratedCount,
            'average_rating' => $avgRating,
            'normal_ms' => $normal,
            'allowance_ms' => $allowanceMs,
            'standard_ms' => $normal + $allowanceMs,
        ];
    }
}
