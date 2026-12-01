<?php

namespace App\Modules\Operations\Http\Controllers;

use App\Modules\Operations\Http\Resources\OperatorResource;
use App\Modules\Operations\Models\Operator;
use App\Support\Http\CrudController;
use App\Support\Tenancy\TenantRule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

final class OperatorController extends CrudController
{
    protected function model(): string { return Operator::class; }

    protected function resource(): string { return OperatorResource::class; }

    protected function permission(): string { return 'operators'; }

    protected function customFieldEntity(): ?string { return 'operator'; }

    protected function label(): string { return 'Operator'; }

    protected function with(): array { return ['team', 'skillLevel']; }

    protected function searchColumns(): array
    {
        return request()->user()?->hasPermission('operators.manage') ? ['code', 'display_name'] : ['code'];
    }

    protected function sorts(): array
    {
        return ['code' => 'code', 'created_at' => 'created_at'];
    }

    protected function defaultSort(): string { return 'code'; }

    protected function filters(): array
    {
        return ['organization_id' => 'organization_id', 'team_id' => 'team_id', 'active' => 'active'];
    }

    protected function rules(Request $request, ?Model $existing): array
    {
        $org = $existing?->organization_id ?? $request->input('organization_id');
        $req = $existing ? 'sometimes' : 'required';

        return [
            'organization_id' => $existing ? ['prohibited'] : ['required', 'uuid', TenantRule::exists('organizations')],
            'team_id' => ['sometimes', 'nullable', 'uuid', TenantRule::inOrganization('teams', $org)],
            'code' => [$req, 'string', 'max:40', 'regex:/^[A-Za-z0-9][A-Za-z0-9._-]*$/', EquipmentController::uniqueIn('operators', 'code', $org, $existing)],
            'display_name' => ['sometimes', 'nullable', 'string', 'max:160'],
            'skill_level_value_id' => ['sometimes', 'nullable', 'uuid', TenantRule::exists('classification_values')],
            'active' => ['sometimes', 'boolean'],
        ];
    }
}
