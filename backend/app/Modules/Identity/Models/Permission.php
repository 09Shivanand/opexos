<?php

namespace App\Modules\Identity\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Global permission catalogue entry (code-owned, see config/permissions.php).
 *
 * @property string $key
 * @property string $module
 * @property string $description
 */
class Permission extends Model
{
    use HasUuids;

    protected $fillable = ['key', 'module', 'description'];
}
