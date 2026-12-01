<?php

namespace App\Modules\Intelligence\Capabilities;

use App\Modules\Identity\Models\User;
use App\Modules\Improvement\Models\Recommendation;
use App\Modules\Intelligence\Context\FindingContextBuilder;
use App\Modules\Intelligence\Models\AiInteraction;
use Illuminate\Database\Eloquent\Model;

/**
 * Proposes recommendations for an approved finding. They are created as "proposed": a
 * person must accept (or edit and accept) before anyone can approve them, and neither the
 * requester nor the person who accepted may approve.
 */
final class RecommendationSuggestions implements Capability
{
    public function __construct(private readonly FindingContextBuilder $finding) {}

    public function name(): string
    {
        return 'recommendations';
    }

    public function context(Model $subject, array $params): array
    {
        return $this->finding->build($subject);
    }

    public function check(array $output, array $context): array
    {
        $refs = [...array_column($context['evidence'], 'ref'), $context['finding']['ref']];
        $errors = [];
        $n = count($output['recommendations'] ?? []);
        if ($n < 1 || $n > 5) {
            $errors[] = '/recommendations: between 1 and 5 suggestions.';
        }
        foreach ($output['recommendations'] ?? [] as $i => $r) {
            foreach ($r['evidence_refs'] ?? [] as $ref) {
                if (! in_array($ref, $refs, true)) {
                    $errors[] = "/recommendations/{$i}: cites evidence that is not in the context ({$ref}).";
                }
            }
        }

        return $errors;
    }

    public function apply(AiInteraction $interaction, Model $subject, array $output, array $context, ?User $user): array
    {
        $ids = [];
        foreach ($output['recommendations'] as $r) {
            $ids[] = Recommendation::create([
                'organization_id' => $subject->organization_id, 'finding_id' => $subject->id,
                'title' => mb_strimwidth($r['title'], 0, 255), 'rationale' => $r['rationale'], 'expected_impact' => $r['expected_impact'],
                'effort' => $r['effort'], 'priority' => $r['priority'], 'status' => 'proposed', 'origin' => 'ai',
                'ai_interaction_id' => $interaction->id, 'confidence' => $r['confidence'], 'assumptions' => array_values($r['assumptions']),
                'evidence_refs' => array_values($r['evidence_refs']), 'created_by' => $user?->id,
            ])->id;
        }

        return ['recommendation_ids' => $ids];
    }
}
