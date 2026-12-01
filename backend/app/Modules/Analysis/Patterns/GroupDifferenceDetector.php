<?php

namespace App\Modules\Analysis\Patterns;

use App\Modules\Analysis\Services\StudyDataset;

/** Operators, shifts or batches that differ significantly on the same element. */
final class GroupDifferenceDetector implements Detector
{
    public const LABELS = ['operator' => 'Operator', 'shift' => 'Shift', 'batch' => 'Batch'];

    public function key(): string
    {
        return 'group_difference';
    }

    public function detect(StudyDataset $data, array $analysis): array
    {
        $out = [];
        foreach (self::LABELS as $dim => $label) {
            foreach ($analysis["comparison:{$dim}"]['elements'] ?? [] as $el) {
                foreach ($el['pairs'] as $pi => $p) {
                    if (! $p['comparable'] || $p['p_value'] === null || $p['p_value'] >= 0.05 || abs($p['difference_pct'] ?? 0) < 0.05) {
                        continue;
                    }
                    [$slow, $fast] = $p['difference_s'] > 0 ? [$p['a'], $p['b']] : [$p['b'], $p['a']];
                    $means = [];
                    foreach ($el['groups'] as $g) {
                        $means[$g['id']] = $g['stats']['mean_s'];
                    }
                    $name = Fmt::name($el['element']);
                    $figures = ['difference_pct' => Fmt::pct(abs($p['difference_pct'])), 'slow_mean_s' => Fmt::s($means[$slow['id']]), 'fast_mean_s' => Fmt::s($means[$fast['id']]), 'p_value' => round($p['p_value'], 3)];
                    $out[] = new PatternCandidate($this->key(), "group:{$dim}:{$el['element']['key']}:{$slow['id']}:{$fast['id']}", "{$label} difference on {$name}",
                        "On {$name}, {$label} {$slow['label']} takes {$figures['difference_pct']} % longer than {$fast['label']} ({$figures['slow_mean_s']} s vs {$figures['fast_mean_s']} s, p = {$figures['p_value']}). {$p['verdict']}",
                        $figures, [['type' => 'metric', 'ref' => "comparison/{$dim}:elements[{$el['element']['key']}].pairs[{$pi}].p_value", 'label' => $name]],
                        min(1.0, abs($p['difference_pct'])) * (1 - $p['p_value']));
                }
            }
        }

        return $out;
    }
}
