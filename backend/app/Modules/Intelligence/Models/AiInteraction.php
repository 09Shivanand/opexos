<?php

namespace App\Modules\Intelligence\Models;

use App\Modules\Identity\Models\User;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One AI call: what was asked (capability, prompt version, context references), what came
 * back, and what a person decided. Append-only in the database except for completing a
 * queued call and recording the review.
 *
 * @property string $status queued|succeeded|rejected_schema|rejected_grounding|rejected_policy|failed
 * @property array<string, mixed>|null $output
 */
class AiInteraction extends Model
{
    use BelongsToTenant, HasUuids;

    public const UPDATED_AT = null;

    public const CAPABILITIES = ['classification', 'patterns', 'findings', 'recommendations', 'report_drafting'];

    protected $fillable = ['user_id', 'capability', 'subject_type', 'subject_id', 'provider', 'model', 'prompt_version', 'context_refs', 'input_hash', 'output', 'tokens_in', 'tokens_out', 'latency_ms', 'cost_estimate', 'status', 'failure'];

    protected $attributes = ['context_refs' => '[]', 'status' => 'queued', 'tokens_in' => 0, 'tokens_out' => 0, 'latency_ms' => 0];

    protected function casts(): array
    {
        return ['context_refs' => 'array', 'output' => 'array', 'tokens_in' => 'integer', 'tokens_out' => 'integer', 'latency_ms' => 'integer', 'cost_estimate' => 'float', 'reviewed_at' => 'datetime', 'created_at' => 'datetime', 'review_items' => 'array'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    /** @return array<string, list<string>> ids of what this call created, by kind */
    public function applied(): array
    {
        return $this->output['applied'] ?? [];
    }
}
