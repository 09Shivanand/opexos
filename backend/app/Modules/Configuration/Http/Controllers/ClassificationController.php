<?php

namespace App\Modules\Configuration\Http\Controllers;

use App\Modules\Configuration\Models\ClassificationScheme;
use App\Modules\Configuration\Models\ClassificationValue;
use App\Support\Exceptions\DomainRuleViolation;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Classification schemes and values (motion, value class, delay reasons, study types ...).
 * Reading is open to every workspace user (forms need the lists); changes need configuration.manage.
 */
final class ClassificationController
{
    public function index(Request $request): JsonResponse
    {
        $request->validate(['applies_to' => ['nullable', Rule::in(['observation', 'finding', 'equipment', 'operator', 'study', 'recommendation'])], 'code' => ['nullable', 'string']]);
        $schemes = ClassificationScheme::query()->with('values')
            ->when($request->input('applies_to'), fn ($q, $v) => $q->where('applies_to', $v))
            ->when($request->input('code'), fn ($q, $v) => $q->where('code', $v))
            ->when(! $request->boolean('include_inactive'), fn ($q) => $q->where('active', true))
            ->orderBy('applies_to')->orderBy('sort_order')->orderBy('name')->get();

        return ApiResponse::ok($schemes->map(fn ($s) => $this->present($s, $request->boolean('include_inactive'))));
    }

    public function storeScheme(Request $request): JsonResponse
    {
        $this->authorize($request);
        $data = $request->validate([
            'code' => ['required', 'string', 'regex:/^[a-z][a-z0-9_]{0,59}$/'],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'applies_to' => ['required', Rule::in(['observation', 'finding', 'equipment', 'operator', 'study', 'recommendation'])],
            'is_multi' => ['sometimes', 'boolean'],
        ]);
        if (ClassificationScheme::query()->whereNull('template_key')->where('code', $data['code'])->exists()) {
            throw new DomainRuleViolation('A list with this code already exists.', 'duplicate_code');
        }
        $scheme = ClassificationScheme::create($data + ['is_customised' => true]);

        return ApiResponse::created($this->present($scheme->load('values'), true), 'List created.');
    }

    public function updateScheme(Request $request, string $scheme): JsonResponse
    {
        $this->authorize($request);
        $model = $this->scheme($scheme);
        $data = $request->validate(['name' => ['sometimes', 'string', 'max:120'], 'description' => ['sometimes', 'nullable', 'string', 'max:500'], 'is_multi' => ['sometimes', 'boolean'], 'active' => ['sometimes', 'boolean']]);
        $model->fill($data + ['is_customised' => true])->save();

        return ApiResponse::ok($this->present($model->load('values'), true), 'List saved.');
    }

    public function storeValue(Request $request, string $scheme): JsonResponse
    {
        $this->authorize($request);
        $model = $this->scheme($scheme);
        $data = $request->validate($this->valueRules(true) + ['code' => ['required', 'string', 'regex:/^[a-z][a-z0-9_]{0,59}$/', Rule::unique('classification_values', 'code')->where('scheme_id', $model->id)]]);
        $this->guardMeta($model, $data);
        ClassificationValue::create($data + ['scheme_id' => $model->id, 'sort_order' => (int) $model->values()->max('sort_order') + 1, 'is_customised' => true]);

        return ApiResponse::created($this->present($model->fresh('values'), true), 'Value added.');
    }

    public function updateValue(Request $request, string $value): JsonResponse
    {
        $this->authorize($request);
        abort_unless(Str::isUuid($value), 404);
        $model = ClassificationValue::query()->with('scheme')->findOrFail($value);
        $data = $request->validate($this->valueRules(false));
        $this->guardMeta($model->scheme, $data);
        $model->fill($data + ['is_customised' => true])->save();

        return ApiResponse::ok($this->present($model->scheme->fresh('values'), true), 'Value saved.');
    }

    /** Values used by data are deactivated, never deleted. */
    public function destroyValue(Request $request, string $value): JsonResponse
    {
        $this->authorize($request);
        abort_unless(Str::isUuid($value), 404);
        $model = ClassificationValue::query()->with('scheme')->findOrFail($value);
        $used = DB::table('observation_classifications')->where('value_id', $model->id)->exists()
            || DB::table('findings')->where('category_value_id', $model->id)->orWhere('severity_value_id', $model->id)->exists()
            || DB::table('studies')->where('study_type_value_id', $model->id)->exists()
            || DB::table('equipment')->where('type_value_id', $model->id)->exists()
            || DB::table('process_nodes')->where('default_value_class_value_id', $model->id)->exists();
        if ($used) {
            $model->update(['active' => false, 'is_customised' => true]);

            return ApiResponse::ok($this->present($model->scheme->fresh('values'), true), 'This value is in use, so it was deactivated instead of deleted.');
        }
        $model->delete();

        return ApiResponse::ok($this->present($model->scheme->fresh('values'), true), 'Value deleted.');
    }

    public function reorder(Request $request, string $scheme): JsonResponse
    {
        $this->authorize($request);
        $model = $this->scheme($scheme);
        $ids = $request->validate(['value_ids' => ['required', 'array'], 'value_ids.*' => ['uuid']])['value_ids'];
        DB::transaction(function () use ($ids, $model) {
            foreach ($ids as $i => $id) {
                ClassificationValue::query()->where('scheme_id', $model->id)->whereKey($id)->update(['sort_order' => $i, 'is_customised' => true]);
            }
        });

        return ApiResponse::ok($this->present($model->fresh('values'), true), 'Order saved.');
    }

    /** @return array<string, mixed> */
    private function valueRules(bool $creating): array
    {
        $req = $creating ? 'required' : 'sometimes';

        return [
            'label' => [$req, 'string', 'max:120'],
            'description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'semantic' => ['sometimes', 'nullable', Rule::in(ClassificationValue::SEMANTICS)],
            'color' => ['sometimes', 'nullable', Rule::in(['green', 'amber', 'red', 'blue', 'teal', 'slate', 'violet'])],
            'icon' => ['sometimes', 'nullable', 'string', 'max:40', 'regex:/^[a-z0-9-]+$/'],
            'active' => ['sometimes', 'boolean'],
            'meta' => ['sometimes', 'array'],
            'meta.method' => ['sometimes', Rule::in(\App\Modules\Methodology\MethodologyRegistry::liveKeys())],
        ];
    }

    /** @param array<string, mixed> $data */
    private function guardMeta(ClassificationScheme $scheme, array $data): void
    {
        if ($scheme->code === ClassificationScheme::STUDY_TYPE && array_key_exists('meta', $data) && empty($data['meta']['method'])) {
            throw new DomainRuleViolation('A study type must say which study method it uses.', 'study_type_method_required');
        }
        if ($scheme->code !== ClassificationScheme::STUDY_TYPE && isset($data['meta']) && array_diff(array_keys($data['meta']), []) !== []) {
            throw new DomainRuleViolation('Only study types carry extra settings.', 'meta_not_allowed');
        }
    }

    private function scheme(string $id): ClassificationScheme
    {
        abort_unless(Str::isUuid($id), 404);

        return ClassificationScheme::query()->findOrFail($id);
    }

    private function authorize(Request $request): void
    {
        abort_unless($request->user()->hasPermission('configuration.manage'), 403);
    }

    /** @return array<string, mixed> */
    private function present(ClassificationScheme $s, bool $inactive): array
    {
        return [
            'id' => $s->id, 'code' => $s->code, 'name' => $s->name, 'description' => $s->description, 'applies_to' => $s->applies_to,
            'is_multi' => $s->is_multi, 'is_system' => $s->is_system, 'active' => $s->active, 'template_key' => $s->template_key, 'is_customised' => $s->is_customised,
            'values' => $s->values->filter(fn ($v) => $inactive || $v->active)->map(fn ($v) => [
                'id' => $v->id, 'code' => $v->code, 'label' => $v->label, 'description' => $v->description, 'semantic' => $v->semantic,
                'color' => $v->color, 'icon' => $v->icon, 'meta' => (object) ($v->meta ?? []), 'active' => $v->active, 'sort_order' => $v->sort_order,
            ])->values(),
        ];
    }
}
