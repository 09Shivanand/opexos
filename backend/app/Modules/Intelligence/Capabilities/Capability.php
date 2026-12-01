<?php

namespace App\Modules\Intelligence\Capabilities;

use App\Modules\Identity\Models\User;
use App\Modules\Intelligence\Models\AiInteraction;
use Illuminate\Database\Eloquent\Model;

/**
 * One AI capability: what context it sends, how its output is checked beyond the schema,
 * and how an accepted output becomes reviewable suggestions (never final data).
 */
interface Capability
{
    public function name(): string;

    /** @return array<string, mixed> */
    public function context(Model $subject, array $params): array;

    /** Reference checks: ids and codes in the output must exist in the context. @return list<string> */
    public function check(array $output, array $context): array;

    /** Turn the checked output into suggestions. @return array<string, list<string>> ids created, by kind */
    public function apply(AiInteraction $interaction, Model $subject, array $output, array $context, ?User $user): array;
}
