<?php

namespace App\Modules\Improvement\Models;

use App\Modules\Files\Models\StoredFile;
use App\Modules\Identity\Models\User;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The action's history: comments, evidence files and status changes. Append-only. */
class ActionComment extends Model
{
    use BelongsToTenant, HasUuids;

    public const UPDATED_AT = null;

    protected $fillable = ['action_id', 'user_id', 'body', 'file_id', 'kind'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public static function record(Action $action, ?User $user, string $kind, string $body, ?string $fileId = null): self
    {
        return self::create(['action_id' => $action->id, 'user_id' => $user?->id, 'kind' => $kind, 'body' => $body, 'file_id' => $fileId]);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function file(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'file_id');
    }
}
