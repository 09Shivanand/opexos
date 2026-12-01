<?php

namespace App\Support\Http;

use App\Modules\Configuration\Services\CustomFields;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Shared list/show/create/update/delete for organization-owned master data
 * (equipment, teams, shifts, operators, batches ...). Each subclass declares its model,
 * resource, validation and filters; authorization always goes through the model's policy.
 */
abstract class CrudController
{
    /** @return class-string<Model> */
    abstract protected function model(): string;

    /** @return class-string<JsonResource> */
    abstract protected function resource(): string;

    abstract protected function permission(): string;

    /** @return array<string, mixed> */
    abstract protected function rules(Request $request, ?Model $existing): array;

    /** Entity name for configurable custom fields, or null. */
    protected function customFieldEntity(): ?string
    {
        return null;
    }

    /** @return list<string> */
    protected function searchColumns(): array
    {
        return ['name', 'code'];
    }

    /** @return array<string, string> */
    protected function sorts(): array
    {
        return ['name' => 'name', 'code' => 'code', 'created_at' => 'created_at'];
    }

    protected function defaultSort(): string
    {
        return 'name';
    }

    /** @return array<string, string> filter key => column (exact match) */
    protected function filters(): array
    {
        return ['organization_id' => 'organization_id'];
    }

    /** @return list<string> */
    protected function with(): array
    {
        return [];
    }

    /** Domain checks before save (throw DomainRuleViolation). @param array<string, mixed> $data */
    protected function guard(array $data, ?Model $existing): void {}

    protected function beforeDelete(Model $model): void {}

    protected function label(): string
    {
        return 'Record';
    }

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', $this->model());
        $request->validate(['filter' => ['sometimes', 'array']]);

        /** @var Builder $query */
        $query = $this->model()::query()->with($this->with())->visibleTo($request->user(), $this->permission().'.view');
        foreach ($this->filters() as $key => $column) {
            $value = $request->input("filter.{$key}");
            if ($value === null || $value === '') {
                continue;
            }
            match (true) {
                $value === 'true' || $value === 'false' => $query->where($column, $value === 'true'),
                $value === 'null' => $query->whereNull($column),
                default => $query->where($column, $value),
            };
        }
        $this->applyIndexScope($query, $request);
        ListQuery::search($query, $request, $this->searchColumns());
        ListQuery::sort($query, $request, $this->sorts(), $this->defaultSort());

        return ApiResponse::paginated(ListQuery::paginate($query, $request, 50), $this->resource());
    }

    protected function applyIndexScope(Builder $query, Request $request): void {}

    public function show(Request $request, string $id): JsonResponse
    {
        $model = $this->find($id);
        Gate::authorize('view', $model);

        return ApiResponse::ok(new ($this->resource())($model->load($this->with())));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request, null);
        Gate::authorize('create', [$this->model(), $data['organization_id'] ?? null]);

        $model = DB::transaction(function () use ($data) {
            $this->guard($data, null);
            $model = new ($this->model())($data);
            $model->save();

            return $model;
        });

        return ApiResponse::created(new ($this->resource())($model->fresh($this->with())), $this->label().' added.');
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $model = $this->find($id);
        Gate::authorize('update', $model);
        $data = $this->validated($request, $model);

        DB::transaction(function () use ($model, $data) {
            $this->guard($data, $model);
            $model->fill($data)->save();
        });

        return ApiResponse::ok(new ($this->resource())($model->fresh($this->with())), $this->label().' saved.');
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $model = $this->find($id);
        Gate::authorize('delete', $model);
        DB::transaction(function () use ($model) {
            $this->beforeDelete($model);
            $model->delete();
        });

        return ApiResponse::noContent($this->label().' deleted.');
    }

    protected function find(string $id): Model
    {
        abort_unless(\Illuminate\Support\Str::isUuid($id), 404);

        return $this->model()::query()->findOrFail($id);
    }

    /** @return array<string, mixed> */
    protected function validated(Request $request, ?Model $existing): array
    {
        $rules = $this->rules($request, $existing);
        $entity = $this->customFieldEntity();
        $fields = $entity ? app(CustomFields::class) : null;
        if ($fields) {
            $rules += $fields->rules($entity, $existing !== null);
        }

        $data = $request->validate($rules, [], $fields ? $fields->attributes($entity) : []);
        if ($fields && array_key_exists('custom_fields', $data)) {
            $data['custom_fields'] = $fields->normalise($entity, $data['custom_fields'], $existing?->custom_fields ?? []);
        }

        return $data;
    }
}
