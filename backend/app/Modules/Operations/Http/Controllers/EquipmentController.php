<?php

namespace App\Modules\Operations\Http\Controllers;

use App\Modules\Operations\Http\Resources\EquipmentResource;
use App\Modules\Operations\Models\Equipment;
use App\Support\Http\CrudController;
use App\Support\Tenancy\TenantRule;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class EquipmentController extends CrudController
{
    protected function model(): string { return Equipment::class; }

    protected function resource(): string { return EquipmentResource::class; }

    protected function permission(): string { return 'equipment'; }

    protected function customFieldEntity(): ?string { return 'equipment'; }

    protected function label(): string { return 'Equipment'; }

    protected function with(): array { return ['orgUnit', 'type']; }

    protected function filters(): array
    {
        return ['organization_id' => 'organization_id', 'org_unit_id' => 'org_unit_id', 'type_value_id' => 'type_value_id', 'active' => 'active'];
    }

    protected function rules(Request $request, ?Model $existing): array
    {
        $org = $existing?->organization_id ?? $request->input('organization_id');
        $req = $existing ? 'sometimes' : 'required';

        return [
            'organization_id' => $existing ? ['prohibited'] : ['required', 'uuid', TenantRule::exists('organizations')],
            'org_unit_id' => ['sometimes', 'nullable', 'uuid', TenantRule::inOrganization('org_units', $org)],
            'code' => [$req, 'string', 'max:40', 'regex:/^[A-Za-z0-9][A-Za-z0-9._\/-]*$/', self::uniqueIn('equipment', 'code', $org, $existing)],
            'name' => [$req, 'string', 'max:160'],
            'type_value_id' => ['sometimes', 'nullable', 'uuid', TenantRule::exists('classification_values')],
            'manufacturer' => ['sometimes', 'nullable', 'string', 'max:120'],
            'model' => ['sometimes', 'nullable', 'string', 'max:120'],
            'serial_number' => ['sometimes', 'nullable', 'string', 'max:120'],
            'active' => ['sometimes', 'boolean'],
        ];
    }

    /** Case-insensitive uniqueness within one organization, ignoring soft-deleted rows. */
    public static function uniqueIn(string $table, string $column, ?string $organizationId, ?Model $existing): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($table, $column, $organizationId, $existing) {
            if (! is_string($organizationId)) {
                return;
            }
            $taken = DB::table($table)->where('organization_id', $organizationId)->whereNull('deleted_at')
                ->whereRaw("lower({$column}) = ?", [mb_strtolower((string) $value)])
                ->when($existing, fn ($q) => $q->where('id', '!=', $existing->getKey()))
                ->exists();
            if ($taken) {
                $fail('This is already used in this organization.');
            }
        };
    }
}
