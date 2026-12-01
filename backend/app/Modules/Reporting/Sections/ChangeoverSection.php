<?php

namespace App\Modules\Reporting\Sections;

use App\Modules\Reporting\Document\ReportContext;

/** SMED: the changeover as observed, internal versus external work, and the conversion plan. */
final class ChangeoverSection extends Section
{
    private const ACTIONS = ['keep' => 'Keep', 'externalize' => 'Move to external', 'eliminate' => 'Eliminate', 'reduce' => 'Reduce'];

    public function type(): string
    {
        return 'changeover_analysis';
    }

    public function title(ReportContext $c): string
    {
        return 'Changeover analysis (SMED)';
    }

    protected function blocks(ReportContext $c): ?array
    {
        $a = $c->analysis('smed');
        if (! $a || ! ($a['applicable'] ?? false) || $a['changeovers'] === 0) {
            return null;
        }
        $cur = $a['current'];
        $prop = $a['proposed'];
        $annual = $a['annual'];

        $blocks = [
            self::facts([
                ['Changeovers observed', (string) $a['changeovers']],
                ['Average changeover (all work)', self::secs($a['changeover_stats']['mean_s'])],
                ['Shortest / longest', self::secs($a['changeover_stats']['min_s']).' / '.self::secs($a['changeover_stats']['max_s'])],
                ['Machine stopped today (internal)', self::secs($cur['internal_s'])],
                ['Done while running today (external)', self::secs($cur['external_s'])],
                ['Machine stopped with the plan', self::secs($prop['internal_s'])],
                ['Planned reduction of machine-stopped time', self::pct($a['internal_reduction_share'])],
                ['Machine hours freed per year', $annual['hours_freed_per_year'] !== null ? number_format($annual['hours_freed_per_year'], 1).' h at '.number_format($annual['changeovers_per_year'], 0).' changeovers a year' : null],
                ['Value per year', $annual['value_per_year'] !== null ? number_format($annual['value_per_year'], 0) : null],
            ]),
            self::chart('segments', 'How long is the machine stopped, today and with the plan?', [
                'labels' => ['Today', 'With the plan'], 'unit' => 's',
                'series' => [
                    ['name' => 'Internal (machine stopped)', 'key' => 'internal', 'values' => [$cur['internal_s'], $prop['internal_s']]],
                    ['name' => 'External (machine running)', 'key' => 'external', 'values' => [$cur['external_s'], $prop['external_s']]],
                ],
            ]),
        ];

        $saving = array_values(array_filter($a['elements'], fn ($e) => $e['internal_saving_s'] > 0));
        usort($saving, fn ($x, $y) => $y['internal_saving_s'] <=> $x['internal_saving_s']);
        if ($saving) {
            $blocks[] = self::chart('bar', 'Which actions free the most machine time per changeover?', [
                'labels' => array_map(fn ($e) => trim(($e['code'] ?? '').' '.$e['name']).' — '.strtolower(self::ACTIONS[$e['action']]), $saving),
                'values' => array_column($saving, 'internal_saving_s'), 'unit' => 's',
            ]);
        }

        $blocks[] = self::table(
            [['element', 'Element'], ['time', 'Per changeover (s)', 'number:1'], ['today', 'Today'], ['action', 'Plan'], ['internal', 'Internal with plan (s)', 'number:1'], ['saving', 'Saving (s)', 'number:1'], ['note', 'Note']],
            array_map(fn ($e) => [
                trim(($e['code'] ?? '').' '.$e['name']), $e['per_changeover_s'],
                $e['type'] === null ? 'Not classified (counted internal)' : ucfirst($e['type']),
                self::ACTIONS[$e['action']].($e['action'] === 'reduce' ? ' by '.rtrim(rtrim(number_format((float) $e['reduction_pct'], 1), '0'), '.').' %' : ''),
                $e['proposed_internal_s'], $e['internal_saving_s'], $e['note'] ?? '',
            ], $a['elements']),
            'Times are the average per changeover over '.$a['changeovers'].' observed changeover(s). The plan is the analyst\'s proposal; savings are confirmed by timing changeovers after the change.'
        );

        if (count($a['run']) >= 2) {
            $blocks[] = self::chart('run', 'How much does the changeover vary from one to the next?', [
                'labels' => array_column($a['run'], 'index'), 'values' => array_column($a['run'], 'total_s'),
                'mean' => $a['changeover_stats']['mean_s'], 'unit' => 's',
            ]);
        }
        foreach ($a['notes'] as $n) {
            $blocks[] = self::note($n);
        }

        return $blocks;
    }
}
