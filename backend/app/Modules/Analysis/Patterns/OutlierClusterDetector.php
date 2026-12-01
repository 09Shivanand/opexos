<?php

namespace App\Modules\Analysis\Patterns;

use App\Modules\Analysis\Services\StudyAnalysisService;
use App\Modules\Analysis\Services\StudyDataset;

/** Outliers of an element that concentrate in one shift, batch or day. */
final class OutlierClusterDetector implements Detector
{
    public function key(): string
    {
        return 'outlier_cluster';
    }

    public function detect(StudyDataset $data, array $analysis): array
    {
        $byId = array_column($data->rows, null, 'id');
        $labels = new StudyAnalysisService;
        $out = [];
        foreach ($analysis['time']['elements'] as $e) {
            $ids = array_column($e['outliers'], 'observation_id');
            if (count($ids) < 3) {
                continue;
            }
            foreach (['shift' => 'shift_id', 'batch' => 'batch_id', 'day' => null] as $dim => $col) {
                $groups = [];
                foreach ($ids as $id) {
                    $g = $col ? ($byId[$id][$col] ?? null) : substr((string) $byId[$id]['started_at'], 0, 10);
                    if ($g !== null) {
                        $groups[$g][] = $id;
                    }
                }
                if (! $groups) {
                    continue;
                }
                uasort($groups, fn ($a, $b) => count($b) <=> count($a));
                $top = array_key_first($groups);
                $n = count($groups[$top]);
                if ($n < 3 || $n / count($ids) < 2 / 3) {
                    continue;
                }
                $name = Fmt::name($e['element']);
                $groupLabel = $col ? $labels->label($dim, $top) : $top;
                $figures = ['outliers_in_group' => $n, 'outliers' => count($ids)];
                $out[] = new PatternCandidate($this->key(), "outliers:{$e['element']['key']}:{$dim}:{$top}", "Outliers cluster: {$name}",
                    "{$n} of {$figures['outliers']} unusual times on {$name} happened in the same {$dim} ({$groupLabel}).",
                    $figures, array_map(fn ($id) => ['type' => 'observation', 'ref' => $id], $groups[$top]), 0.3 + 0.1 * $n);
                break;
            }
        }

        return $out;
    }
}
