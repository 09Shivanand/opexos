<?php

namespace App\Modules\Configuration\Http\Controllers;

use App\Modules\Configuration\Models\CustomFieldDefinition;
use App\Support\Exceptions\DomainRuleViolation;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class CustomFieldController
{
    /** Table name per entity, to check whether values exist before risky changes. */
    private const TABLES = ['org_unit' => 'org_units', 'equipment' => 'equipment', 'batch' => 'batches', 'study' => 'studies', 'observation' => 'observations', 'operator' => 'operators'];

    public function index(Request $request): JsonResponse
    {
        $request->validate(['entity' => ['nullable', Rule::in(CustomFieldDefinition::ENTITIES)]]);
        $defs = CustomFieldDefinition::query()
            ->when($request->input('entity'), fn ($q, $v) => $q->where('entity', $v))
            ->when(! $request->boolean('include_inactive'), fn ($q) => $q->where('active', true))
            ->orderBy('entity')->orderBy('sort_order')->orderBy('label')->get();

        return ApiResponse::ok($defs->map(fn ($d) => $this->present($d)));
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize($request);
        $data = $request->validate($this->rules(true) + [
            'entity' => ['required', Rule::in(CustomFieldDefinition::ENTITIES)],
            'key' => ['required', 'string', 'regex:/^[a-z][a-z0-9_]{0,59}$/', Rule::unique('custom_field_definitions', 'key')->where('entity', $request->input('entity'))->where('tenant_id', app(\App\Support\Tenancy\TenantContext::class)->requireId())],
            'type' => ['required', Rule::in(CustomFieldDefinition::TYPES)],
        ]);
        $this->guardOptions($data);
        $def = CustomFieldDefinition::create($data + ['is_customised' => true, 'sort_order' => (int) CustomFieldDefinition::query()->where('entity', $data['entity'])->max('sort_order') + 1]);

        return ApiResponse::created($this->present($def), 'Field added.');
    }

    public function update(Request $request, string $field): JsonResponse
    {
        $this->authorize($request);
        $def = $this->find($field);
        $data = $request->validate($this->rules(false) + ['type' => ['sometimes', Rule::in(CustomFieldDefinition::TYPES)], 'key' => ['prohibited'], 'entity' => ['prohibited']]);
        if (isset($data['type']) && $data['type'] !== $def->type && $this->hasValues($def)) {
            throw new DomainRuleViolation('The type cannot change once records have a value for this field. Deactivate it and add a new field.', 'field_in_use');
        }
        $this->guardOptions([...$def->only(['type', 'options']), ...$data]);
        $def->fill($data + ['is_customised' => true])->save();

        return ApiResponse::ok($this->present($def), 'Field saved.');
    }

    public function destroy(Request $request, string $field): JsonResponse
    {
        $this->authorize($request);
        $def = $this->find($field);
        if ($this->hasValues($def)) {
            $def->update(['active' => false, 'is_customised' => true]);

            return ApiResponse::ok($this->present($def), 'Records use this field, so it was deactivated instead of deleted.');
        }
        $def->delete();

        return ApiResponse::noContent('Field deleted.');
    }

    private function hasValues(CustomFieldDefinition $def): bool
    {
        return DB::table(self::TABLES[$def->entity])->whereRaw('jsonb_exists(custom_fields, ?)', [$def->key])->exists();
    }

    /** @return array<string, mixed> */
    private function rules(bool $creating): array
    {
        return [
            'label' => [$creating ? 'required' : 'sometimes', 'string', 'max:120'],
            'help' => ['sometimes', 'nullable', 'string', 'max:255'],
            'options' => ['sometimes', 'array', 'max:100'],
            'options.*' => ['string', 'max:120', 'distinct'],
            'unit' => ['sometimes', 'nullable', 'string', 'max:30'],
            'required' => ['sometimes', 'boolean'],
            'min' => ['sometimes', 'nullable', 'numeric'],
            'max' => ['sometimes', 'nullable', 'numeric', 'gte:min'],
            'regex' => ['sometimes', 'nullable', 'string', 'max:255'],
            'active' => ['sometimes', 'boolean'],
        ];
    }

    /** @param array<string, mixed> $data */
    private function guardOptions(array $data): void
    {
        $needs = in_array($data['type'] ?? null, ['select', 'multi_select'], true);
        if ($needs && empty($data['options'])) {
            throw new DomainRuleViolation('List fields need at least one option.', 'options_required');
        }
        if (! empty($data['regex']) && @preg_match($data['regex'], '') === false) {
            throw new DomainRuleViolation('The pattern is not a valid regular expression.', 'invalid_regex');
        }
    }

    private function find(string $id): CustomFieldDefinition
    {
        abort_unless(Str::isUuid($id), 404);

        return CustomFieldDefinition::query()->findOrFail($id);
    }

    private function authorize(Request $request): void
    {
        abort_unless($request->user()->hasPermission('configuration.manage'), 403);
    }

    /** @return array<string, mixed> */
    private function present(CustomFieldDefinition $d): array
    {
        return ['id' => $d->id, 'entity' => $d->entity, 'key' => $d->key, 'label' => $d->label, 'help' => $d->help, 'type' => $d->type, 'options' => $d->options ?? [], 'unit' => $d->unit, 'required' => $d->required, 'min' => $d->min, 'max' => $d->max, 'regex' => $d->regex, 'active' => $d->active, 'template_key' => $d->template_key, 'is_customised' => $d->is_customised];
    }
}
