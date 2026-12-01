<?php

namespace App\Modules\Intelligence\Services;

use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Identity\Models\User;
use App\Modules\Intelligence\Models\AiInteraction;

/**
 * Records a person's decision on one AI suggestion and keeps the interaction's overall
 * decision in step: accepted, edited (accepted with changes), rejected, or partially accepted.
 */
final class AiReviewRecorder
{
    public const DECISIONS = ['accepted', 'edited', 'rejected'];

    public function __construct(private readonly AuditLogger $audit) {}

    public function record(?string $interactionId, string $itemId, string $decision, User $reviewer, ?string $note = null): void
    {
        if (! $interactionId || ! in_array($decision, self::DECISIONS, true)) {
            return;
        }
        $i = AiInteraction::query()->find($interactionId);
        if (! $i) {
            return;
        }
        $items = $i->review_items ?? [];
        $items[$itemId] = ['decision' => $decision, 'by' => $reviewer->id, 'at' => now()->toIso8601String()];
        $decisions = array_unique(array_column($items, 'decision'));
        $overall = match (true) {
            $decisions === ['accepted'] => 'accepted',
            $decisions === ['rejected'] => 'rejected',
            ! in_array('rejected', $decisions, true) => 'edited',
            default => 'partially_accepted',
        };
        $i->forceFill(['review_items' => $items, 'review_decision' => $overall, 'reviewer_id' => $reviewer->id, 'reviewed_at' => now(), 'review_note' => $note ? mb_strimwidth($note, 0, 2000) : $i->review_note])->save();
        $this->audit->record('ai.suggestion_reviewed', null, null, ['ai_interaction_id' => $i->id, 'capability' => $i->capability, 'item_id' => $itemId, 'decision' => $decision], $note ? ['note' => $note] : [], $reviewer);
    }
}
