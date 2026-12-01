<?php

namespace App\Modules\Files\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Metadata of a binary stored in object storage. Bytes never live in PostgreSQL.
 *
 * @property string $id
 * @property string $disk
 * @property string $path
 * @property string $category
 * @property string $original_name
 * @property string $mime_type
 * @property int $size_bytes
 */
class StoredFile extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'files';

    protected $fillable = ['disk', 'path', 'category', 'original_name', 'mime_type', 'size_bytes', 'checksum_sha256', 'version', 'previous_version_id', 'uploaded_by'];

    protected function casts(): array
    {
        return ['size_bytes' => 'integer', 'version' => 'integer'];
    }

    public function extension(): string
    {
        return strtolower(pathinfo($this->original_name, PATHINFO_EXTENSION));
    }

    public function auditLabel(): string
    {
        return $this->original_name;
    }
}
