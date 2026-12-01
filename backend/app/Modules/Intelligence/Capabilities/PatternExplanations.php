<?php

namespace App\Modules\Intelligence\Capabilities;

use App\Modules\Analysis\Models\StudyPattern;
use App\Modules\Analysis\Patterns\PatternDetector;
use App\Modules\Identity\Models\User;
use App\Modules\Intelligence\Context\StudyContextBuilder;
use App\Modules\Intelligence\Models\AiInteraction;
use Illuminate\Database\Eloquent\Model;

/** Ranks and explains detector patterns in plain language; it cannot add patterns. */
final class PatternExplanations implements Capability
{
    public function __construct(private readonly PatternDetector $detector, private readonly StudyContextBuilder $study) {}

    public function name(): string
    {
        return 'patterns';
    }

    public function context(Model $subject, array $params): array
    {
        $this->detector->refresh($subject);
        $ctx = $this->study->build($subject);
        $ctx['patterns'] = array_values(array_filter($ctx['patterns'], fn ($p) => StudyPattern::query()->whereKey($p['id'])->where('status', 'open')->exists()));

        return $ctx;
    }

    public function check(array $output, array $context): array
    {
        $ids = array_column($context['patterns'], 'id');
        $errors = [];
        foreach ($output['patterns'] ?? [] as $i => $p) {
            if (! in_array($p['pattern_id'] ?? null, $ids, true)) {
                $errors[] = "/patterns/{$i}: refers to a pattern the detectors did not produce.";
            }
        }

        return $errors;
    }

    public function apply(AiInteraction $interaction, Model $subject, array $output, array $context, ?User $user): array
    {
        $done = [];
        foreach ($output['patterns'] as $p) {
            $pattern = StudyPattern::query()->find($p['pattern_id']);
            StudyPattern::withoutAuditing(fn () => $pattern->forceFill([
                'explanation' => $p['explanation'], 'hypotheses' => array_values($p['hypotheses']), 'ai_interaction_id' => $interaction->id,
            ])->save());
            $done[] = $pattern->id;
        }

        return ['pattern_ids' => $done];
    }
}
