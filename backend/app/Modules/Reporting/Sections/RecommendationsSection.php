<?php

namespace App\Modules\Reporting\Sections;

use App\Modules\Improvement\Models\Recommendation;
use App\Modules\Reporting\Document\ReportContext;

final class RecommendationsSection extends Section
{
    public function type(): string
    {
        return 'recommendations';
    }

    public function title(ReportContext $c): string
    {
        return $c->term('recommendation', true);
    }

    protected function blocks(ReportContext $c): ?array
    {
        $recs = $c->recommendations();
        if ($recs->isEmpty()) {
            return [self::p('No '.mb_strtolower($c->term('recommendation', true)).' have been approved yet.')];
        }
        $effort = ['S' => 'Small', 'M' => 'Medium', 'L' => 'Large'];
        $blocks = [self::table(
            [['p', 'Priority', 'integer'], ['title', $c->term('recommendation')], ['finding', 'Addresses'], ['effort', 'Effort'], ['impact', 'Expected impact'], ['owner', 'Owner'], ['status', 'Status']],
            $recs->map(fn (Recommendation $r) => [
                $r->priority, $r->title, $r->finding?->title ?? '–', $effort[$r->effort] ?? '–',
                $r->impact_value !== null ? trim(number_format($r->impact_value, 0).' '.($r->impact_currency ?? '').' '.($r->impact_unit ?? '')) : ($r->expected_impact ? mb_strimwidth($r->expected_impact, 0, 80, '…') : '–'),
                $r->owner?->name ?? '–', $r->status === 'implemented' ? 'Implemented' : 'Approved',
            ])->all(),
        )];
        foreach ($recs as $r) {
            $blocks[] = self::heading($r->title);
            $blocks[] = self::p($r->rationale);
            $blocks[] = self::facts([
                ['Expected impact', $r->expected_impact],
                ['Assumptions', $r->assumptions ? implode('; ', $r->assumptions) : null],
                ['Origin', $r->origin === 'ai' ? 'Suggested by AI, accepted and approved by people' : null],
            ]);
        }

        return $blocks;
    }
}
