<?php

namespace App\Modules\Operations\Models;

use App\Modules\Files\Models\StoredFile;
use App\Support\Authorization\ScopesToOrganizations;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DataImport extends Model
{
    use BelongsToTenant, HasUuids, ScopesToOrganizations;

    protected $fillable = ['organization_id', 'entity', 'file_id', 'status', 'rows_total', 'rows_valid', 'rows_created', 'rows_updated', 'errors', 'preview', 'failure', 'created_by', 'committed_at'];

    protected $attributes = ['errors' => '[]', 'preview' => '[]', 'status' => 'queued'];

    protected function casts(): array
    {
        return ['errors' => 'array', 'preview' => 'array', 'committed_at' => 'datetime'];
    }

    public function file(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'file_id');
    }
}
