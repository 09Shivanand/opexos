<?php

namespace App\Modules\Organization\Http\Requests;

use App\Modules\Configuration\Services\CustomFields;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantRule;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class OrgUnitRequest extends FormRequest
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
            'organization_id' => $creating ? ['required', 'uuid', TenantRule::exists('organizations')] : ['prohibited'],
            'parent_id' => ['sometimes', 'nullable', 'uuid', TenantRule::exists('org_units')],
            'level_type_id' => [$req, 'uuid', TenantRule::exists('org_level_types')],
            'code' => [$req, 'string', 'max:40', 'regex:/^[A-Za-z0-9][A-Za-z0-9._-]*$/', $this->uniqueCode()],
            'name' => [$req, 'string', 'max:160'],
            'description' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            ...app(CustomFields::class)->rules('org_unit', ! $this->isMethod('post')),
        ];
    }

    public function messages(): array
    {
        return [
            'organization_id.prohibited' => 'An org unit cannot be moved to another organization.',
        ];
    }

    public function attributes(): array
    {
        return app(CustomFields::class)->attributes('org_unit');
    }

    /** @return array<string, mixed> */
    public function validated($key = null, $default = null)
    {
        $data = parent::validated($key, $default);
        if ($key === null && array_key_exists('custom_fields', $data)) {
            $data['custom_fields'] = app(CustomFields::class)->normalise('org_unit', $data['custom_fields'], $this->route('org_unit')?->custom_fields ?? []);
        }

        return $data;
    }

    private function uniqueCode(): Closure
    {
        $unit = $this->route('org_unit');
        $organizationId = $unit?->organization_id ?? $this->input('organization_id');

        return function (string $attribute, mixed $value, Closure $fail) use ($unit, $organizationId) {
            if (! is_string($organizationId)) {
                return;
            }
            $taken = DB::table('org_units')
                ->where('tenant_id', app(TenantContext::class)->requireId())
                ->where('organization_id', $organizationId)
                ->whereNull('deleted_at')
                ->whereRaw('lower(code) = ?', [mb_strtolower((string) $value)])
                ->when($unit, fn ($q) => $q->where('id', '!=', $unit->id))
                ->exists();
            if ($taken) {
                $fail('This code is already used in this organization.');
            }
        };
    }
}
