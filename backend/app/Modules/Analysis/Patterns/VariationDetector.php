<?php

namespace App\Modules\Analysis\Patterns;

use App\Modules\Analysis\Services\StudyDataset;

/** Elements (and the whole cycle) whose time varies far more than a stable method would. */
final class VariationDetector implements Detector
{
    public const CV = 0.25;

    public function key(): string
    {
        return 'unusual_variation';
    }

    public function detect(StudyDataset $data, array $analysis): array
    {
        $out = [];
        foreach ($analysis['time']['elements'] as $e) {
            $s = $e['stats'];
            if ($s['n'] < 5 || ($s['cv'] ?? 0) < self::CV) {
                continue;
            }
            $name = Fmt::name($e['element']);
            $figures = ['cv_pct' => Fmt::pct($s['cv']), 'mean_s' => Fmt::s($s['mean_s']), 'min_s' => Fmt::s($s['min_s']), 'max_s' => Fmt::s($s['max_s']), 'n' => $s['n']];
            $out[] = new PatternCandidate($this->key(), 'variation:'.$e['element']['key'], "Unstable time: {$name}",
                "{$name} varies widely: coefficient of variation {$figures['cv_pct']} % (mean {$figures['mean_s']} s, range {$figures['min_s']}–{$figures['max_s']} s, n = {$figures['n']}).",
                $figures, [['type' => 'metric', 'ref' => "time:elements[{$e['element']['key']}].stats.cv", 'label' => $name], ...array_map(fn ($o) => ['type' => 'observation', 'ref' => $o['observation_id']], $e['outliers'])],
                min(1.0, $s['cv']));
        }
        $c = $analysis['cycle'];
        if (($c['applicable'] ?? false) && $c['cycles_complete'] >= 5 && ($c['stats']['cv'] ?? 0) >= 0.15) {
            $figures = ['cv_pct' => Fmt::pct($c['stats']['cv']), 'mean_s' => Fmt::s($c['stats']['mean_s']), 'min_s' => Fmt::s($c['stats']['min_s']), 'max_s' => Fmt::s($c['stats']['max_s']), 'cycles' => $c['cycles_complete']];
            $out[] = new PatternCandidate($this->key(), 'variation:cycle', 'Unstable cycle time',
                "Cycle time varies widely: coefficient of variation {$figures['cv_pct']} % across {$figures['cycles']} cycles (mean {$figures['mean_s']} s, range {$figures['min_s']}–{$figures['max_s']} s).",
                $figures, [['type' => 'metric', 'ref' => 'cycle:stats.cv']], min(1.0, $c['stats']['cv'] * 1.5));
        }

        return $out;
    }
}
