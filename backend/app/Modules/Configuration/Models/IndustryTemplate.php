<?php

namespace App\Modules\Configuration\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Global, platform-owned. */
class IndustryTemplate extends Model
{
    use HasUuids;

    protected $fillable = ['code', 'name', 'description', 'status'];

    public function versions(): HasMany
    {
        return $this->hasMany(TemplateVersion::class, 'template_id');
    }

    public function latestPublished(): ?TemplateVersion
    {
        return $this->versions()->where('status', 'published')->get()
            ->sortByDesc(fn (TemplateVersion $v) => $v->version, SORT_NATURAL)->first();
    }
}
