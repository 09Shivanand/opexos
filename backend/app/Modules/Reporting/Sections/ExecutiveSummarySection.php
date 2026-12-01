<?php

namespace App\Modules\Reporting\Sections;

use App\Modules\Reporting\Document\ReportContext;

/** Approved written summary, followed by the key figures it rests on. */
final class ExecutiveSummarySection extends Section
{
    public function type(): string
    {
        return 'executive_summary';
    }

    public function title(ReportContext $c): string
    {
        return 'Executive summary';
    }

    protected function blocks(ReportContext $c): array
    {
        $blocks = [];
        if ($text = $c->narrative('executive_summary')) {
            foreach (preg_split('/\n{2,}/', trim($text)) as $para) {
                $blocks[] = self::p(trim($para));
            }
        }

        $findings = $c->findings();
        $high = $findings->filter(fn ($f) => in_array($f->severity?->semantic, ['high', 'critical'], true))->count();
        $facts = [];
        if ($c->isStudy()) {
            $s = $c->analysis('summary');
            $facts = [
                ['Valid observations', $s ? (string) ($c->analysis('time')['observation_count'] ?? 0) : null],
                ['Complete '.$c->term('cycle', true), $s && $s['cycle_mean_s'] !== null ? (string) $s['cycles_complete'] : null],
                ['Average '.mb_strtolower($c->term('cycle')).' time', $s && $s['cycle_mean_s'] !== null ? self::secs($s['cycle_mean_s']) : null],
                ['Value-added share', $s && $s['va_share'] !== null ? self::pct($s['va_share']) : null],
                ['Waiting share', $s && $s['waiting_share'] ? self::pct($s['waiting_share']) : null],
            ];
        } else {
            $facts = [[$c->term('study', true), (string) $c->studies()->count()]];
        }
        $facts[] = ['Approved '.mb_strtolower($c->term('finding', true)), $findings->count().($high ? " ({$high} high or critical)" : '')];
        $facts[] = ['Approved '.mb_strtolower($c->term('recommendation', true)), (string) $c->recommendations()->count()];
        $open = $c->actions()->whereIn('status', \App\Modules\Improvement\Models\Action::ACTIVE);
        $facts[] = [$c->term('action', true).' open', $open->count().($open->filter->isOverdue()->count() ? ' ('.$open->filter->isOverdue()->count().' overdue)' : '')];
        $blocks[] = self::heading('Key figures');
        $blocks[] = self::facts($facts);

        return $blocks;
    }
}
