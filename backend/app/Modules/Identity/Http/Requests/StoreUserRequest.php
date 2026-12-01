<?php

namespace App\Modules\Identity\Http\Requests;

use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantRule;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // controller authorizes via policy
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:160'],
            'email' => ['required', 'string', 'email:rfc', 'max:254', $this->uniqueEmail()],
            'password' => ['required', 'string', 'max:200', self::passwordRule()],
            'job_title' => ['nullable', 'string', 'max:120'],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
            'locale' => ['nullable', 'string', 'max:10'],
            'timezone' => ['nullable', 'timezone:all'],
            'roles' => ['sometimes', 'array', 'max:20'],
            'roles.*.role_id' => ['required', 'uuid', TenantRule::exists('roles')],
            'roles.*.organization_id' => ['nullable', 'uuid', TenantRule::exists('organizations')],
        ];
    }

    public static function passwordRule(): Password
    {
        $rule = Password::min(app(\App\Support\Settings\WorkspaceSettings::class)->passwordMinLength())->mixedCase()->numbers();

        return app()->isProduction() ? $rule->uncompromised() : $rule;
    }

    protected function uniqueEmail(?string $ignoreId = null): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($ignoreId) {
            $exists = DB::table('users')
                ->where('tenant_id', app(TenantContext::class)->requireId())
                ->whereNull('deleted_at')
                ->whereRaw('lower(email) = ?', [mb_strtolower((string) $value)])
                ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
                ->exists();
            if ($exists) {
                $fail('A user with this email already exists in this workspace.');
            }
        };
    }
}
