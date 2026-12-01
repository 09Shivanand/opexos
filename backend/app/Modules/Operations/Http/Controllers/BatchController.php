<?php

namespace App\Modules\Operations\Http\Controllers;

use App\Modules\Operations\Http\Resources\BatchResource;
use App\Modules\Operations\Models\Batch;
use App\Support\Http\CrudController;
use App\Support\Tenancy\TenantRule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class BatchController extends CrudController
{
    protected function model(): string { return Batch::class; }

    protected function resource(): string { return BatchResource::class; }

    protected function permission(): string { return 'batches'; }

    protected function customFieldEntity(): ?string { return 'batch'; }

    protected function label(): string { return 'Batch'; }

    protected function with(): array { return ['orgUnit']; }

    protected function searchColumns(): array { return ['batch_no', 'product', 'campaign']; }

    protected function sorts(): array
    {
        return ['batch_no' => 'batch_no', 'started_at' => 'started_at', 'planned_start' => 'planned_start', 'created_at' => 'created_at'];
    }

    protected function defaultSort(): string { return '-created_at'; }

    protected function filters(): array
    {
        return ['organization_id' => 'organization_id', 'org_unit_id' => 'org_unit_id', 'status' => 'status', 'campaign' => 'campaign'];
    }

    protected function rules(Request $request, ?Model $existing): array
    {
        $org = $existing?->organization_id ?? $request->input('organization_id');
        $req = $existing ? 'sometimes' : 'required';

        return [
            'organization_id' => $existing ? ['prohibited'] : ['required', 'uuid', TenantRule::exists('organizations')],
            'org_unit_id' => ['sometimes', 'nullable', 'uuid', TenantRule::inOrganization('org_units', $org)],
            'batch_no' => [$req, 'string', 'max:60', 'regex:/^[A-Za-z0-9][A-Za-z0-9._\/-]*$/', EquipmentController::uniqueIn('batches', 'batch_no', $org, $existing)],
            'product' => ['sometimes', 'nullable', 'string', 'max:160'],
            'campaign' => ['sometimes', 'nullable', 'string', 'max:120'],
            'stage' => ['sometimes', 'nullable', 'string', 'max:120'],
            'planned_start' => ['sometimes', 'nullable', 'date'],
            'started_at' => ['sometimes', 'nullable', 'date'],
            'ended_at' => ['sometimes', 'nullable', 'date', 'after_or_equal:started_at'],
            'status' => ['sometimes', Rule::in(Batch::STATUSES)],
        ];
    }
}
