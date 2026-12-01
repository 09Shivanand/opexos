<?php

namespace App\Modules\Organization\Http\Requests;

use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class OrganizationRequest extends FormRequest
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
            'code' => [$req, 'string', 'max:40', 'regex:/^[A-Za-z0-9][A-Za-z0-9._-]*$/', $this->uniqueCode()],
            'name' => [$req, 'string', 'max:160'],
            'industry_code' => ['sometimes', 'nullable', 'string', 'max:40', 'regex:/^[a-z][a-z0-9_]*$/'],
            'description' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'status' => ['sometimes', Rule::in(['active', 'archived'])],
        ];
    }

    private function uniqueCode(): Closure
    {
        $ignore = $this->route('organization')?->id;

        return function (string $attribute, mixed $value, Closure $fail) use ($ignore) {
            $taken = DB::table('organizations')
                ->where('tenant_id', app(TenantContext::class)->requireId())
                ->whereNull('deleted_at')
                ->whereRaw('lower(code) = ?', [mb_strtolower((string) $value)])
                ->when($ignore, fn ($q) => $q->where('id', '!=', $ignore))
                ->exists();
            if ($taken) {
                $fail('This code is already used by another organization.');
            }
        };
    }
}
