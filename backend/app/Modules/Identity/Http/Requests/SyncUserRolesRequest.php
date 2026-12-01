<?php

namespace App\Modules\Identity\Http\Requests;

use App\Support\Tenancy\TenantRule;
use Illuminate\Foundation\Http\FormRequest;

class SyncUserRolesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'roles' => ['present', 'array', 'max:20'],
            'roles.*.role_id' => ['required', 'uuid', TenantRule::exists('roles')],
            'roles.*.organization_id' => ['nullable', 'uuid', TenantRule::exists('organizations')],
        ];
    }
}
