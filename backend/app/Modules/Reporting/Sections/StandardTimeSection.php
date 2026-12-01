<?php

namespace App\Modules\Reporting\Sections;

use App\Modules\Reporting\Document\ReportContext;

final class StandardTimeSection extends Section
{
    public function type(): string
    {
        return 'standard_time';
    }

    public function title(ReportContext $c): string
    {
        return 'Standard time';
    }

    protected function blocks(ReportContext $c): ?array
    {
        $time = $c->analysis('time');
        if (! $time || ! $time['elements'] || $c->study()->method === 'work_sampling') {
            return null;
        }
        $rows = [];
        $total = 0.0;
        foreach ($time['elements'] as $e) {
            $st = $e['standard_time'];
            $total += $st['standard_s'] ?? 0;
            $rows[] = [
                trim(($e['element']['code'] ?? '').' '.$e['element']['name']),
                $st['n'], $st['observed_s'], $st['average_rating'], $st['normal_s'], $st['allowance_s'], $st['standard_s'],
                $e['sample_size']['enough'] === true ? 'Enough' : ($e['sample_size']['more_needed'] !== null ? $e['sample_size']['more_needed'].' more' : '–'),
            ];
        }
        $blocks = [
            self::p(match ($time['settings']['allowance_method'] ?? 'percent') {
                'fixed_seconds' => 'Standard time = normal time + a fixed allowance of '.number_format((float) $time['settings']['allowance_seconds'], 1).' s per occurrence. Normal time = mean observed time × performance rating ÷ 100.',
                'none' => 'Standard time = normal time (no allowance). Normal time = mean observed time × performance rating ÷ 100.',
                default => 'Standard time = normal time × (1 + allowance %). Normal time = mean observed time × performance rating ÷ 100.',
            }.' Each step is shown so the result can be checked.'),
            self::table([
                ['element', $c->term('element')], ['n', 'n', 'integer'], ['observed', 'Observed (s)', 'number:1'], ['rating', 'Avg rating', 'number:0'],
                ['normal', 'Normal (s)', 'number:1'], ['allowance', 'Allowance (s)', 'number:1'], ['standard', 'Standard (s)', 'number:1'], ['sample', 'Sample size'],
            ], $rows),
            self::facts([['Total standard time per '.mb_strtolower($c->term('cycle')), self::secs($total)]]),
        ];
        $blocks[] = match ($time['settings']['rating_method'] ?? 'none') {
            'per_observation' => self::note('Each observation was rated by the observer; unrated observations count as normal pace (100).'),
            'study_level' => self::note('One performance rating of '.$time['settings']['study_rating'].' was applied to the whole study.'),
            default => self::note('Performance rating was not applied in this study, so normal time equals observed time.'),
        };

        return $blocks;
    }
}
