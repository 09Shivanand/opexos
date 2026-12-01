<?php

namespace App\Modules\Analysis\Patterns;

use App\Modules\Analysis\Services\StudyDataset;
use App\Modules\Configuration\Models\ClassificationScheme;

final class RecurringDelayDetector implements Detector
{
    public function key(): string
    {
        return 'recurring_delay';
    }

    public function detect(StudyDataset $data, array $analysis): array
    {
        $d = $analysis['delays'];
        $out = [];
        foreach ($d['reasons'] as $r) {
            $recurring = $d['cycle_count'] > 0 ? ($r['cycle_frequency'] ?? 0) >= 0.25 : $r['count'] >= 3;
            if (! $recurring || $r['count'] < 2) {
                continue;
            }
            $figures = ['occurrences' => $r['count'], 'cycles_affected' => $r['cycles_affected'], 'cycles' => $d['cycle_count'], 'cycle_share_pct' => Fmt::pct($r['cycle_frequency'] ?? 0), 'time_lost_s' => Fmt::s($r['time_s']), 'mean_s' => Fmt::s($r['mean_s'])];
            $where = implode(', ', array_map(fn ($e) => $e['code'] ?: $e['name'], $r['elements']));
            $statement = $d['cycle_count'] > 0
                ? "“{$r['label']}” delayed {$figures['cycles_affected']} of {$figures['cycles']} cycles ({$figures['cycle_share_pct']} %), costing {$figures['time_lost_s']} s in total ({$figures['mean_s']} s each), at {$where}."
                : "“{$r['label']}” occurred {$figures['occurrences']} times, costing {$figures['time_lost_s']} s in total, at {$where}.";
            $rows = array_values(array_filter($data->rows, fn ($x) => (StudyDataset::classOf($x, ClassificationScheme::DELAY_REASON)['value_id'] ?? null) === $r['value_id']));
            $out[] = new PatternCandidate($this->key(), 'delay:'.$r['value_id'], "Recurring delay: {$r['label']}", $statement, $figures,
                [['type' => 'metric', 'ref' => "delays:reasons[{$r['value_id']}].time_s", 'label' => $r['label']], ...array_map(fn ($x) => ['type' => 'observation', 'ref' => $x['id']], array_slice($rows, 0, 20))],
                ($r['share_of_delay'] ?? 0) * ($d['delay_share'] ?? 0) + ($r['cycle_frequency'] ?? 0) / 4);
        }

        return $out;
    }
}
