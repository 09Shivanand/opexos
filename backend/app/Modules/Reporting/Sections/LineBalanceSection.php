<?php

namespace App\Modules\Reporting\Sections;

use App\Modules\Reporting\Document\ReportContext;

/** Line balancing: takt, station loads (yamazumi), the bottleneck and the proposed balance. */
final class LineBalanceSection extends Section
{
    public function type(): string
    {
        return 'line_balance';
    }

    public function title(ReportContext $c): string
    {
        return 'Line balance and takt';
    }

    protected function blocks(ReportContext $c): ?array
    {
        $a = $c->analysis('line-balance');
        if (! $a || ! ($a['applicable'] ?? false) || $a['tasks'] === []) {
            return null;
        }
        $m = $a['current'];
        $p = $a['proposal'];

        $blocks = [
            self::facts([
                ['Takt time', self::secs($a['takt_s'])],
                ['Work content per unit', self::secs($a['work_content_s'])],
                ['Task time basis', $a['time_basis'] === 'observed' ? 'Observed mean' : 'Standard time'],
                ['Stations today', $m['stations'] ? (string) $m['stations'] : null],
                ['Line cycle time today (largest load)', $m['cycle_time_s'] !== null ? self::secs($m['cycle_time_s']).' at '.$m['bottleneck'] : null],
                ['Balance efficiency today', $m['efficiency'] !== null ? self::pct($m['efficiency']) : null],
                ['Capacity today', $m['capacity_per_hour'] !== null ? number_format($m['capacity_per_hour'], 1).' per hour' : null],
                ['Meets takt today', $m['meets_takt'] === null ? null : ($m['meets_takt'] ? 'Yes' : 'No')],
                ['Theoretical minimum stations', $a['min_stations'] !== null ? (string) $a['min_stations'] : null],
            ]),
        ];

        if ($a['stations'] !== []) {
            $blocks[] = self::chart('yamazumi', 'How is the work spread over the stations today?', self::yamazumi($a['stations'], $a['takt_s']));
            $blocks[] = self::table(
                [['station', 'Station'], ['tasks', 'Tasks'], ['load', 'Load (s)', 'number:1'], ['util', 'Of takt', 'percent:1'], ['idle', 'Idle per unit (s)', 'number:1']],
                array_map(fn ($s) => [trim($s['code'].' '.$s['name']), implode(', ', array_map(fn ($t) => $t['code'] ?? $t['name'], $s['tasks'])) ?: '–', $s['load_s'], $s['utilisation'], $s['idle_s']], $a['stations']),
            );
        }

        if ($p !== null) {
            $pm = $p['metrics'];
            $blocks[] = self::heading('Proposed balance');
            $blocks[] = self::p(sprintf(
                'Assigning the longest task that fits under takt first%s gives %d station(s) with a line cycle time of %s and %s balance efficiency%s.',
                match ($a['precedence_mode']) { 'sequence' => ', keeping the task order', 'custom' => ', respecting the stated precedence', default => '' },
                $pm['stations'], self::secs($pm['cycle_time_s']), self::pct($pm['efficiency']),
                $m['stations'] ? sprintf(' (today: %d station(s), %s)', $m['stations'], self::pct($m['efficiency'])) : ''
            ));
            $blocks[] = self::chart('yamazumi', 'What would a balance against takt look like?', self::yamazumi($p['stations'], $a['takt_s']));
        }

        $blocks[] = self::table(
            [['task', 'Task'], ['time', 'Time per unit (s)', 'number:1'], ['freq', 'Per cycle', 'number:2'], ['n', 'n', 'integer'], ['station', 'Station today']],
            array_map(fn ($t) => [trim(($t['code'] ?? '').' '.$t['name']), $t['time_s'], $t['frequency'], $t['n'], $t['station'] ?? '–'], $a['tasks']),
            'Task time = '.($a['time_basis'] === 'observed' ? 'observed mean' : 'standard time').' × occurrences per cycle.'
        );
        foreach ($a['notes'] as $n) {
            $blocks[] = self::note($n);
        }

        return $blocks;
    }

    /** @param list<array<string, mixed>> $stations */
    private static function yamazumi(array $stations, ?float $takt): array
    {
        return [
            'stations' => array_map(fn ($s) => [
                'label' => $s['code'], 'total' => $s['load_s'],
                'segments' => array_map(fn ($t) => ['label' => $t['code'] ?? $t['name'], 'value' => $t['time_s']], $s['tasks']),
            ], $stations),
            'takt' => $takt, 'unit' => 's',
        ];
    }
}
