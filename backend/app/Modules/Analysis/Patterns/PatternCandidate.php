<?php

namespace App\Modules\Analysis\Patterns;

final class PatternCandidate
{
    /**
     * @param  array<string, int|float|string|null>  $figures  every number in the statement, named
     * @param  list<array{type: string, ref: string, label?: string}>  $evidence  metric keys and observation ids
     */
    /** Stable identity of the pattern; long keys (several element ids) are hashed to fit storage. */
    public readonly string $fingerprint;

    public function __construct(
        public readonly string $detector,
        string $fingerprint,
        public readonly string $title,
        public readonly string $statement,
        public readonly array $figures,
        public readonly array $evidence,
        public readonly float $score,
    ) {
        $this->fingerprint = strlen($fingerprint) <= 120 ? $fingerprint : mb_substr($detector, 0, 30).':'.hash('sha256', $fingerprint);
    }
}
