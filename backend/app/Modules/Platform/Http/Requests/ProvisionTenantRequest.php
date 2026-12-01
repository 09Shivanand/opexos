<?php

namespace App\Modules\Platform\Http\Requests;

use App\Modules\Identity\Http\Requests\StoreUserRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProvisionTenantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'slug' => ['required', 'string', 'min:2', 'max:63', 'regex:/^[a-z0-9]([a-z0-9-]*[a-z0-9])?$/', Rule::unique('tenants', 'slug'), Rule::notIn(config('opexos.tenancy.reserved_slugs'))],
            'name' => ['required', 'string', 'max:160'],
            'locale' => ['sometimes', 'string', 'max:10'],
            'timezone' => ['sometimes', 'timezone:all'],
            'currency' => ['sometimes', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
            'unit_system' => ['sometimes', Rule::in(['metric', 'imperial'])],
            'date_format' => ['sometimes', 'string', 'max:32'],
            'is_demo' => ['sometimes', 'boolean'],
            'admin.name' => ['required', 'string', 'max:160'],
            'admin.email' => ['required', 'string', 'email:rfc', 'max:254'],
            'admin.password' => ['required', 'string', 'max:200', StoreUserRequest::passwordRule()],
        ];
    }
}
