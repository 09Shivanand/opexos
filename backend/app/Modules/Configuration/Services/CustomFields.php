<?php

namespace App\Modules\Configuration\Services;

use App\Modules\Configuration\Models\CustomFieldDefinition;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * Builds validation rules for an entity's configurable fields and normalises submitted values.
 * Unknown keys are rejected, so unvalidated data can never be stored.
 */
final class CustomFields
{
    /** @var array<string, Collection<int, CustomFieldDefinition>> */
    private array $cache = [];

    /** @return Collection<int, CustomFieldDefinition> */
    public function definitions(string $entity): Collection
    {
        return $this->cache[$entity] ??= CustomFieldDefinition::query()
            ->where('entity', $entity)->where('active', true)
            ->orderBy('sort_order')->orderBy('label')->get();
    }

    /**
     * @return array<string, mixed> rules keyed for Laravel's validator
     */
    public function rules(string $entity, bool $partial = false, string $prefix = 'custom_fields'): array
    {
        $defs = $this->definitions($entity);
        $keys = $defs->pluck('key')->all();

        $rules = [$prefix => ['sometimes', 'array', ...($keys === [] ? ['max:0'] : ['array:'.implode(',', $keys)])]];

        foreach ($defs as $def) {
            $field = "{$prefix}.{$def->key}";
            $base = $def->required && ! $partial ? ['required_with:'.$prefix] : ['nullable'];

            $rules[$field] = match ($def->type) {
                'text' => [...$base, 'string', 'max:255', ...($def->regex ? ['regex:'.$def->regex] : [])],
                'long_text' => [...$base, 'string', 'max:5000'],
                'integer' => [...$base, 'integer', ...$this->bounds($def)],
                'number', 'decimal' => [...$base, 'numeric', ...$this->bounds($def)],
                'boolean' => [...$base, 'boolean'],
                'date' => [...$base, 'date_format:Y-m-d'],
                'datetime' => [...$base, 'date'],
                'select' => [...$base, Rule::in($def->options)],
                'multi_select' => [...$base, 'array'],
                'unit_value' => [...$base, 'array:value,unit'],
            };
            if ($def->type === 'multi_select') {
                $rules[$field.'.*'] = [Rule::in($def->options)];
            }
            if ($def->type === 'unit_value') {
                $rules[$field.'.value'] = ['required_with:'.$field, 'numeric', ...$this->bounds($def)];
                $rules[$field.'.unit'] = ['required_with:'.$field, 'string', 'max:30'];
            }
        }

        return $rules;
    }

    /** @return array<string, string> attribute names for messages */
    public function attributes(string $entity, string $prefix = 'custom_fields'): array
    {
        return $this->definitions($entity)->mapWithKeys(fn ($d) => ["{$prefix}.{$d->key}" => $d->label])->all();
    }

    /**
     * Casts validated values to their declared types and merges into existing values.
     *
     * @param  array<string, mixed>|null  $values
     * @param  array<string, mixed>  $existing
     * @return array<string, mixed>
     */
    public function normalise(string $entity, ?array $values, array $existing = []): array
    {
        if ($values === null) {
            return $existing;
        }
        $defs = $this->definitions($entity)->keyBy('key');
        $out = $existing;

        foreach ($values as $key => $value) {
            $def = $defs->get($key);
            if ($def === null) {
                continue;
            }
            if ($value === null || $value === '') {
                unset($out[$key]);

                continue;
            }
            $out[$key] = match ($def->type) {
                'integer' => (int) $value,
                'number', 'decimal' => (float) $value,
                'boolean' => (bool) $value,
                'unit_value' => ['value' => (float) $value['value'], 'unit' => (string) $value['unit']],
                'multi_select' => array_values(array_unique($value)),
                default => $value,
            };
        }

        return $out;
    }

    /** @return list<string> */
    private function bounds(CustomFieldDefinition $def): array
    {
        return array_values(array_filter([
            $def->min !== null ? 'min:'.$def->min : null,
            $def->max !== null ? 'max:'.$def->max : null,
        ]));
    }
}
