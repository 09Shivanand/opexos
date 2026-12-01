<?php

namespace App\Modules\Observation\Models;

use App\Modules\Files\Models\StoredFile;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Evidence (photo, video, audio, document). Append-only. */
class ObservationAttachment extends Model
{
    use BelongsToTenant, HasUuids;

    public const UPDATED_AT = null;

    protected $fillable = ['observation_id', 'file_id', 'kind', 'caption', 'uploaded_by'];

    public function file(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'file_id');
    }
}
