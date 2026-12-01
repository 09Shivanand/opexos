<?php

namespace App\Modules\Identity\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Modules\Identity\Models\Role */
class RoleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'key' => $this->key,
            'name' => $this->name,
            'description' => $this->description,
            'is_system' => $this->is_system,
            'is_locked' => $this->key === 'tenant_admin',
            'users_count' => $this->when(array_key_exists('users_count', $this->resource->getAttributes()), fn () => (int) $this->resource->getAttributes()['users_count']),
            'permissions' => $this->whenLoaded('permissions', fn () => $this->permissions->pluck('key')->sort()->values()),
        ];
    }
}
