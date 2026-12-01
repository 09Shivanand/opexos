<?php

namespace App\Modules\Organization\Http\Requests;

use App\Support\Tenancy\TenantRule;
use Illuminate\Foundation\Http\FormRequest;

class OrgLevelTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $creating = $this->isMethod('post');
        $req = $creating ? 'required' : 'sometimes';

        return [
            'code' => $creating ? ['required', 'string', 'regex:/^[a-z][a-z0-9_]{0,39}$/', TenantRule::unique('org_level_types', 'code')] : ['prohibited'],
            'name' => [$req, 'string', 'max:80'],
            'plural_name' => [$req, 'string', 'max:80'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:65535'],
            'allows_root' => ['sometimes', 'boolean'],
            'allowed_parent_codes' => ['sometimes', 'array', 'max:30'],
            'allowed_parent_codes.*' => ['string', 'distinct', 'regex:/^[a-z][a-z0-9_]{0,39}$/'],
        ];
    }

    public function messages(): array
    {
        return ['code.prohibited' => 'Level codes cannot be changed once created.'];
    }
}
