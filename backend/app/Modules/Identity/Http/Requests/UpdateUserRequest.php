<?php

namespace App\Modules\Identity\Http\Requests;

use Illuminate\Validation\Rule;

class UpdateUserRequest extends StoreUserRequest
{
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:160'],
            'email' => ['sometimes', 'string', 'email:rfc', 'max:254', $this->uniqueEmail($this->route('user')?->id)],
            'password' => ['sometimes', 'string', 'max:200', self::passwordRule()],
            'job_title' => ['sometimes', 'nullable', 'string', 'max:120'],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
            'locale' => ['sometimes', 'nullable', 'string', 'max:10'],
            'timezone' => ['sometimes', 'nullable', 'timezone:all'],
        ];
    }
}
