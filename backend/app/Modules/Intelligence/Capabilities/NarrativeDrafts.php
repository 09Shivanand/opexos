<?php

namespace App\Modules\Intelligence\Capabilities;

use App\Modules\Identity\Models\User;
use App\Modules\Intelligence\Context\ReportContextBuilder;
use App\Modules\Intelligence\Models\AiInteraction;
use App\Modules\Reporting\Models\ReportNarrative;
use Illuminate\Database\Eloquent\Model;

/**
 * Drafts report narrative from approved findings, approved recommendations and computed
 * figures. Drafts never replace approved text and are printed only after a person approves.
 */
final class NarrativeDrafts implements Capability
{
    public function __construct(private readonly ReportContextBuilder $report) {}

    public function name(): string
    {
        return 'report_drafting';
    }

    public function context(Model $subject, array $params): array
    {
        return ['sections_requested' => array_values($params['sections'] ?? ReportNarrative::SECTIONS)] + $this->report->build($subject);
    }

    public function check(array $output, array $context): array
    {
        $errors = [];
        foreach ($output['sections'] ?? [] as $i => $s) {
            if (! in_array($s['section'] ?? null, $context['sections_requested'], true)) {
                $errors[] = "/sections/{$i}: section was not requested.";
            }
        }

        return $errors;
    }

    public function apply(AiInteraction $interaction, Model $subject, array $output, array $context, ?User $user): array
    {
        $scope = $subject->getMorphClass();
        $created = [];
        $skipped = [];
        foreach ($output['sections'] as $s) {
            $n = ReportNarrative::query()->firstOrNew(['scope_type' => $scope, 'scope_id' => $subject->getKey(), 'section' => $s['section']]);
            if ($n->exists && $n->status === 'approved') {
                $skipped[] = $s['section'];

                continue;
            }
            $n->fill(['content' => $s['content'], 'origin' => 'ai', 'ai_interaction_id' => $interaction->id, 'status' => 'draft', 'updated_by' => $user?->id])->save();
            $created[] = $n->id;
        }

        return ['narrative_ids' => $created, 'skipped_approved' => $skipped];
    }
}
