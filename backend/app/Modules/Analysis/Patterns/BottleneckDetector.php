<?php

namespace App\Modules\Analysis\Patterns;

use App\Modules\Analysis\Services\StudyDataset;

/** The element that takes the largest share of the cycle, when that share is large. */
final class BottleneckDetector implements Detector
{
    public const SHARE = 0.30;

    public function key(): string
    {
        return 'bottleneck';
    }

    public function detect(StudyDataset $data, array $analysis): array
    {
        $c = $analysis['cycle'];
        if (! ($c['applicable'] ?? false) || $c['cycles_complete'] < 3 || count($c['contribution']) < 3) {
            return [];
        }
        $top = $c['contribution'][0];
        if (($top['share'] ?? 0) < self::SHARE) {
            return [];
        }
        $name = Fmt::name($top['element']);
        $cv = null;
        foreach ($analysis['time']['elements'] as $e) {
            if ($e['element']['key'] === $top['element']['key']) {
                $cv = $e['stats']['cv'];
            }
        }
        $figures = ['share_pct' => Fmt::pct($top['share']), 'mean_s' => Fmt::s($top['mean_s']), 'cycle_mean_s' => Fmt::s($c['stats']['mean_s']), 'cv_pct' => $cv !== null ? Fmt::pct($cv) : null];

        return [new PatternCandidate($this->key(), 'bottleneck:'.$top['element']['key'], "Largest contributor: {$name}",
            "{$name} takes {$figures['share_pct']} % of the cycle (mean {$figures['mean_s']} s of {$figures['cycle_mean_s']} s)".($cv !== null ? ", with a coefficient of variation of {$figures['cv_pct']} %." : '.'),
            $figures, [['type' => 'metric', 'ref' => "cycle:contribution[{$top['element']['key']}].share", 'label' => $name]], $top['share'])];
    }
}
