<?php

namespace App\Modules\Operations\Http\Controllers;

use App\Modules\Operations\Http\Resources\TeamResource;
use App\Modules\Operations\Models\Team;
use App\Support\Http\CrudController;
use App\Support\Tenancy\TenantRule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

final class TeamController extends CrudController
{
    protected function model(): string { return Team::class; }

    protected function resource(): string { return TeamResource::class; }

    protected function permission(): string { return 'teams'; }

    protected function label(): string { return 'Team'; }

    protected function with(): array { return ['orgUnit', 'lead']; }

    protected function filters(): array
    {
        return ['organization_id' => 'organization_id', 'org_unit_id' => 'org_unit_id', 'active' => 'active'];
    }

    protected function applyIndexScope(Builder $query, Request $request): void
    {
        $query->withCount('operators');
    }

    protected function rules(Request $request, ?Model $existing): array
    {
        $org = $existing?->organization_id ?? $request->input('organization_id');
        $req = $existing ? 'sometimes' : 'required';

        return [
            'organization_id' => $existing ? ['prohibited'] : ['required', 'uuid', TenantRule::exists('organizations')],
            'org_unit_id' => ['sometimes', 'nullable', 'uuid', TenantRule::inOrganization('org_units', $org)],
            'code' => [$req, 'string', 'max:40', 'regex:/^[A-Za-z0-9][A-Za-z0-9._-]*$/', EquipmentController::uniqueIn('teams', 'code', $org, $existing)],
            'name' => [$req, 'string', 'max:160'],
            'lead_user_id' => ['sometimes', 'nullable', 'uuid', TenantRule::exists('users')],
            'active' => ['sometimes', 'boolean'],
        ];
    }
}
