<?php

namespace App\Modules\Operations\Http\Controllers;

use App\Modules\Operations\Http\Resources\LocationResource;
use App\Modules\Operations\Models\Location;
use App\Support\Exceptions\DomainRuleViolation;
use App\Support\Http\CrudController;
use App\Support\Tenancy\TenantRule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class LocationController extends CrudController
{
    protected function model(): string { return Location::class; }

    protected function resource(): string { return LocationResource::class; }

    protected function permission(): string { return 'locations'; }

    protected function label(): string { return 'Location'; }

    protected function with(): array { return ['orgUnit', 'parent']; }

    protected function filters(): array
    {
        return ['organization_id' => 'organization_id', 'org_unit_id' => 'org_unit_id', 'parent_id' => 'parent_id', 'kind' => 'kind', 'active' => 'active'];
    }

    protected function rules(Request $request, ?Model $existing): array
    {
        $org = $existing?->organization_id ?? $request->input('organization_id');
        $req = $existing ? 'sometimes' : 'required';

        return [
            'organization_id' => $existing ? ['prohibited'] : ['required', 'uuid', TenantRule::exists('organizations')],
            'org_unit_id' => ['sometimes', 'nullable', 'uuid', TenantRule::inOrganization('org_units', $org)],
            'parent_id' => ['sometimes', 'nullable', 'uuid', TenantRule::inOrganization('locations', $org)],
            'code' => [$req, 'string', 'max:40', 'regex:/^[A-Za-z0-9][A-Za-z0-9._\/-]*$/', EquipmentController::uniqueIn('locations', 'code', $org, $existing)],
            'name' => [$req, 'string', 'max:160'],
            'kind' => ['sometimes', Rule::in(Location::KINDS)],
            'description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'active' => ['sometimes', 'boolean'],
        ];
    }

    protected function guard(array $data, ?Model $existing): void
    {
        // A location cannot sit inside itself or its own descendants.
        $parent = $data['parent_id'] ?? null;
        while ($existing && $parent) {
            if ($parent === $existing->id) {
                throw new DomainRuleViolation('A location cannot be placed inside itself.', 'hierarchy_cycle');
            }
            $parent = Location::query()->whereKey($parent)->value('parent_id');
        }
    }

    protected function beforeDelete(Model $model): void
    {
        if (DB::table('observations')->where('location_id', $model->getKey())->exists()) {
            throw new DomainRuleViolation('Observations were recorded at this location. Deactivate it instead.', 'location_in_use');
        }
    }
}
