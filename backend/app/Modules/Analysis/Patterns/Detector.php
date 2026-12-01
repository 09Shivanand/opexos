<?php

namespace App\Modules\Analysis\Patterns;

use App\Modules\Analysis\Services\StudyDataset;

/**
 * A deterministic pattern detector. It states exact figures computed from valid data and
 * cites its evidence; AI may later explain a candidate but can never invent one.
 */
interface Detector
{
    public function key(): string;

    /**
     * @param  array<string, array<string, mixed>>  $analysis  kind => analysis result
     * @return list<PatternCandidate>
     */
    public function detect(StudyDataset $data, array $analysis): array;
}
