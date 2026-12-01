<?php

namespace App\Modules\Analysis\Patterns;

use App\Modules\Analysis\Services\StudyDataset;

/** Excessive walking/transport or searching. */
final class MovementDetector implements Detector
{
    public const THRESHOLD = 0.08;

    public function key(): string
    {
        return 'excess_movement';
    }

    public function detect(StudyDataset $data, array $analysis): array
    {
        $m = $analysis['motion'];
        $out = [];
        foreach (['walking' => ['walking_share', ['walking', 'transport'], 'Walking and transport'], 'searching' => ['searching_share', ['searching'], 'Searching']] as $k => [$field, $sem, $label]) {
            if (($m[$field] ?? 0) < self::THRESHOLD) {
                continue;
            }
            $rows = array_values(array_filter($data->rows, fn ($r) => StudyDataset::hasSemantic($r, $sem) !== null));
            $byElement = [];
            foreach ($rows as $r) {
                $byElement[$r['element']] = ($byElement[$r['element']] ?? 0) + $r['duration_ms'];
            }
            arsort($byElement);
            $topKey = array_key_first($byElement);
            $figures = ['share_pct' => Fmt::pct($m[$field]), 'time_s' => Fmt::s(array_sum(array_column($rows, 'duration_ms')) / 1000), 'occurrences' => count($rows)];
            $where = $topKey ? ', most of it at '.Fmt::name($data->elementRef($topKey)) : '';
            $out[] = new PatternCandidate($this->key(), "movement:{$k}", "{$label} time",
                "{$label} took {$figures['share_pct']} % of observed time ({$figures['time_s']} s over {$figures['occurrences']} observations){$where}.",
                $figures, [['type' => 'metric', 'ref' => "motion:{$field}"], ...array_map(fn ($r) => ['type' => 'observation', 'ref' => $r['id']], array_slice($rows, 0, 20))],
                $m[$field] * 1.2);
        }

        return $out;
    }
}
