<?php

namespace App\Modules\Configuration\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Global and immutable once published (enforced by a database trigger).
 *
 * @property array<string, mixed> $definition
 */
class TemplateVersion extends Model
{
    use HasUuids;

    protected $fillable = ['template_id', 'version', 'definition', 'checksum', 'status', 'published_at'];

    protected function casts(): array
    {
        return ['definition' => 'array', 'published_at' => 'datetime'];
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(IndustryTemplate::class, 'template_id');
    }
}
