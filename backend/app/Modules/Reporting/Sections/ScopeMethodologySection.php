<?php

namespace App\Modules\Reporting\Sections;

use App\Modules\Process\Models\ProcessNode;
use App\Modules\Reporting\Document\ReportContext;
use Illuminate\Support\Facades\DB;

final class ScopeMethodologySection extends Section
{
    public function type(): string
    {
        return 'scope_methodology';
    }

    public function title(ReportContext $c): string
    {
        return 'Scope and methodology';
    }

    protected function blocks(ReportContext $c): ?array
    {
        $study = $c->study();
        if (! $study) {
            return null;
        }
        $settings = $study->settings ?? [];
        $node = $study->process_node_id ? ProcessNode::query()->find($study->process_node_id) : null;
        $window = DB::table('observations')->where('study_id', $study->id)->where('status', 'submitted')->selectRaw('min(started_at) a, max(started_at) b, count(distinct observer_id) o')->first();

        $blocks = [];
        if ($study->objective) {
            $blocks[] = self::heading('Objective');
            $blocks[] = self::p($study->objective);
        }
        if ($study->scope) {
            $blocks[] = self::heading('Scope');
            $blocks[] = self::p($study->scope);
        }
        $blocks[] = self::heading('Method');
        if ($text = $c->narrative('methodology')) {
            $blocks[] = self::p($text);
        } elseif ($study->methodology) {
            $blocks[] = self::p($study->methodology);
        }
        $blocks[] = self::facts([
            ['Method', self::methodLabel($study->method)],
            ['Process scope', $node ? trim(($node->code ? $node->code.' ' : '').$node->name) : null],
            ['Observation window', $window?->a ? \Carbon\CarbonImmutable::parse($window->a)->format('j M Y').' – '.\Carbon\CarbonImmutable::parse($window->b)->format('j M Y') : null],
            ['Observers', $window ? (string) $window->o : null],
            ['Performance rating', match ($settings['rating_method'] ?? (! empty($settings['rating_enabled']) ? 'per_observation' : 'none')) {
                'per_observation' => 'Rated per observation (100 = normal pace)',
                'study_level' => 'One study-level rating of '.($settings['study_rating'] ?? 100),
                default => 'Not applied',
            }],
            ['Allowance', match ($settings['allowance_method'] ?? 'percent') {
                'fixed_seconds' => number_format((float) ($settings['allowance_seconds'] ?? 0), 1).' s added per occurrence',
                'none' => 'None',
                default => isset($settings['allowance_percent']) ? number_format((float) $settings['allowance_percent'], 1).' % of normal time' : null,
            }],
            ['Target accuracy', isset($settings['accuracy_target']) ? '±'.number_format($settings['accuracy_target'] * 100, 1).' % at '.number_format(($settings['confidence'] ?? 0.95) * 100).' % confidence' : null],
            ['Outlier rule', 'Tukey fences, k = '.($settings['outlier_k'] ?? 1.5).' (flagged, never removed)'],
        ]);
        $blocks[] = self::note('Only submitted observations are analysed. Voided, superseded and excluded observations are kept for audit but not counted; corrections replace the original value with the reason recorded.');

        return $blocks;
    }
}
