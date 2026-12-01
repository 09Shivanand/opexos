<?php

namespace App\Modules\Reporting\Sections;

use App\Modules\Reporting\Document\ReportContext;

final class KpiSection extends Section
{
    public function type(): string
    {
        return 'kpis';
    }

    public function title(ReportContext $c): string
    {
        return 'KPIs against targets';
    }

    protected function blocks(ReportContext $c): ?array
    {
        $kpis = $c->kpis();
        if (! $kpis) {
            return null;
        }
        $statusLabel = ['ok' => 'On target', 'warning' => 'Warning', 'critical' => 'Critical', 'no_data' => 'No data'];
        $rows = array_map(fn ($k) => [
            $k['definition']['name'],
            $k['value'],
            $k['definition']['unit'],
            $k['definition']['target'],
            $statusLabel[$k['status']] ?? $k['status'],
            match ($k['trend']) { 1 => 'Up', -1 => 'Down', 0 => 'Flat', default => '–' },
        ], $kpis);

        return [
            self::table([['kpi', 'KPI'], ['value', 'Value', 'number:2'], ['unit', 'Unit'], ['target', 'Target', 'number:2'], ['status', 'Status'], ['trend', 'Trend']], $rows,
                $c->isStudy() ? 'Computed from the valid observations of this '.mb_strtolower($c->term('study')).'.' : 'Computed from the reviewed '.mb_strtolower($c->term('study', true)).' of this '.mb_strtolower($c->term('project')).'.'),
        ];
    }
}
