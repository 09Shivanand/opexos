<?php

namespace App\Modules\Operations\Http\Controllers;

use App\Modules\Operations\Http\Resources\ShiftResource;
use App\Modules\Operations\Models\Shift;
use App\Modules\Operations\Services\ShiftResolver;
use App\Support\Http\ApiResponse;
use App\Support\Http\CrudController;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantRule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class ShiftController extends CrudController
{
    protected function model(): string { return Shift::class; }

    protected function resource(): string { return ShiftResource::class; }

    protected function permission(): string { return 'teams'; }

    protected function label(): string { return 'Shift'; }

    protected function sorts(): array
    {
        return ['name' => 'name', 'code' => 'code', 'start_time' => 'start_time'];
    }

    protected function defaultSort(): string { return 'start_time'; }

    protected function filters(): array
    {
        return ['organization_id' => 'organization_id', 'active' => 'active'];
    }

    protected function rules(Request $request, ?Model $existing): array
    {
        $org = $existing?->organization_id ?? $request->input('organization_id');
        $req = $existing ? 'sometimes' : 'required';
        $data = $request->all();
        if (! $existing && empty($data['time_zone'])) {
            $request->merge(['time_zone' => app(TenantContext::class)->tenant()->timezone]);
        }

        return [
            'organization_id' => $existing ? ['prohibited'] : ['required', 'uuid', TenantRule::exists('organizations')],
            'code' => [$req, 'string', 'max:40', 'regex:/^[A-Za-z0-9][A-Za-z0-9._-]*$/', EquipmentController::uniqueIn('shifts', 'code', $org, $existing)],
            'name' => [$req, 'string', 'max:120'],
            'start_time' => [$req, 'date_format:H:i'],
            'end_time' => [$req, 'date_format:H:i', 'different:start_time'],
            'time_zone' => ['sometimes', 'timezone:all'],
            'active' => ['sometimes', 'boolean'],
        ];
    }

    /** GET /shifts/resolve?organization_id=&at= — which shift was running at a moment. */
    public function resolve(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Shift::class);
        $data = $request->validate(['organization_id' => ['required', 'uuid'], 'at' => ['required', 'date']]);
        $shifts = Shift::query()->visibleTo($request->user(), 'teams.view')->where('organization_id', $data['organization_id'])->get();
        $shift = ShiftResolver::resolve($shifts, new \DateTimeImmutable($data['at']));

        return ApiResponse::ok($shift ? (new ShiftResource($shift))->resolve($request) : null);
    }
}
