<?php

namespace App\Modules\Reporting\Models;

use App\Modules\Files\Models\StoredFile;
use App\Modules\Identity\Models\User;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One generation of a report. Queued → running → done | failed. The stored file is never
 * regenerated in place: regenerating creates a new run, so history stays truthful.
 *
 * @property string $status
 * @property string $format
 */
class ReportRun extends Model
{
    use BelongsToTenant, HasUuids;

    public const FORMATS = ['pdf', 'xlsx', 'csv'];

    protected $fillable = ['report_template_id', 'scope_type', 'scope_id', 'organization_id', 'format', 'status', 'file_id', 'params', 'ai_sections', 'data_snapshot_hash', 'error', 'requested_by', 'started_at', 'finished_at'];

    protected $attributes = ['status' => 'queued', 'params' => '{}', 'ai_sections' => '[]'];

    protected function casts(): array
    {
        return ['params' => 'array', 'ai_sections' => 'array', 'started_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(ReportTemplate::class, 'report_template_id');
    }

    public function file(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'file_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function auditLabel(): string
    {
        return strtoupper($this->format).' report';
    }
}
