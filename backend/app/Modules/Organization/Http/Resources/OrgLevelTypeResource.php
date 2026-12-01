<?php

namespace App\Modules\Organization\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Modules\Organization\Models\OrgLevelType */
class OrgLevelTypeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'plural_name' => $this->plural_name,
            'sort_order' => $this->sort_order,
            'allows_root' => $this->allows_root,
            'allowed_parent_codes' => $this->allowed_parent_codes ?? [],
        ];
    }
}
