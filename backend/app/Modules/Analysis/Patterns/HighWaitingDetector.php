<?php

namespace App\Modules\Analysis\Patterns;

use App\Modules\Analysis\Services\StudyDataset;

final class HighWaitingDetector implements Detector
{
    public const THRESHOLD = 0.10;

    public function key(): string
    {
        return 'high_waiting';
    }

    public function detect(StudyDataset $data, array $analysis): array
    {
        $m = $analysis['motion'];
        if (($m['waiting_share'] ?? 0) < self::THRESHOLD) {
            return [];
        }
        $waitRows = array_values(array_filter($data->rows, fn ($r) => StudyDataset::hasSemantic($r, ['waiting', 'idle', 'delay']) !== null));
        $waitS = array_sum(array_column($waitRows, 'duration_ms')) / 1000;
        $cycles = [];
        $withWait = [];
        foreach ($data->rows as $r) {
            if ($r['cycle_no'] !== null) {
                $k = $r['observer_id'].'#'.$r['cycle_no'];
                $cycles[$k] = true;
                if (StudyDataset::hasSemantic($r, ['waiting', 'idle', 'delay'])) {
                    $withWait[$k] = true;
                }
            }
        }
        $share = Fmt::pct($m['waiting_share']);
        $figures = ['waiting_share_pct' => $share, 'waiting_s' => Fmt::s($waitS), 'observed_s' => Fmt::s($m['total_s']), 'cycles_with_waiting' => count($withWait), 'cycles' => count($cycles)];
        $statement = "Waiting took {$share} % of observed time ({$figures['waiting_s']} s of {$figures['observed_s']} s)"
            .($cycles ? " and occurred in {$figures['cycles_with_waiting']} of {$figures['cycles']} cycles." : '.');

        return [new PatternCandidate($this->key(), 'high_waiting', 'High waiting time', $statement, $figures,
            [['type' => 'metric', 'ref' => 'motion:waiting_share'], ...array_map(fn ($r) => ['type' => 'observation', 'ref' => $r['id']], array_slice($waitRows, 0, 20))],
            $m['waiting_share'])];
    }
}
