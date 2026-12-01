<?php

namespace App\Modules\Configuration\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TemplateApplication extends Model
{
    use BelongsToTenant, HasUuids;

    public const UPDATED_AT = null;

    public const CREATED_AT = 'applied_at';

    protected $table = 'tenant_template_applications';

    protected $fillable = ['template_version_id', 'organization_id', 'applied_by', 'summary'];

    protected function casts(): array
    {
        return ['summary' => 'array', 'applied_at' => 'datetime'];
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(TemplateVersion::class, 'template_version_id');
    }
}
