<?php

namespace App\Modules\Engagement\Support;

use App\Modules\Methodology\MethodologyRegistry;
use App\Support\Tenancy\TenantRule;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * The only shape study settings may take. Which keys a study accepts comes from its
 * methodology (config/methodologies.php); values are validated here, never free-form JSON.
 *
 *  rating_method             none | per_observation (rated per capture) | study_level (one rating for the study)
 *  rating_enabled            derived: rating_method ≠ none (kept for older clients)
 *  rating_scale              "100_normal" (100 = normal pace)
 *  study_rating              the rating used when rating_method = study_level
 *  allowance_method          percent (normal × (1 + a)) | fixed_seconds (normal + a) | none
 *  allowance_percent         allowance when the method is percent
 *  allowance_seconds         allowance per element occurrence when the method is fixed_seconds
 *  element_allowances        { process_node_id: value } overrides in the method's unit
 *  accuracy_target           e.g. 0.05 for ±5 %
 *  confidence                0.90 | 0.95 | 0.99
 *  timing_tolerance_seconds  device vs wall-clock disagreement before an observation is "suspect"
 *  outlier_k                 Tukey fence multiplier
 *  schemes                   classification scheme ids the capture screen offers
 *  sampling_interval_seconds work sampling
 *  randomised                work sampling
 *  smed_elements             SMED: { element key: { type: internal|external|null, action: keep|externalize|eliminate|reduce, reduction_pct, note } }
 *  changeovers_per_year      SMED: changeovers a year, to turn the saving per changeover into machine hours
 *  downtime_cost_per_hour    SMED: optional value of one hour of machine time
 *  stations                  line balancing: [{ code, name }] in line order
 *  element_stations          line balancing: { element key: station code }
 *  available_minutes_per_period, demand_per_period   line balancing: takt = available ÷ demand
 *  precedence_mode           line balancing: sequence | free | custom
 *  precedence                line balancing: { element key: [predecessor element keys] } (custom)
 *  time_basis                line balancing: standard | observed task time
 *
 *  ideal_cycle_time_s        OEE: ideal (rated) seconds per unit; or ideal_rate_per_hour
 *  oee_target                OEE: target as a fraction (default 0.85)
 *
 * Element keys are the analysis keys "node:{uuid}" or "element:{uuid}".
 */
final class StudySettings
{
    public const ALL_DEFAULTS = [
        'rating_enabled' => false,
        'rating_method' => 'none',
        'rating_scale' => '100_normal',
        'study_rating' => 100,
        'allowance_method' => 'percent',
        'allowance_percent' => 0,
        'allowance_seconds' => 0,
        'element_allowances' => [],
        'accuracy_target' => 0.05,
        'confidence' => 0.95,
        'timing_tolerance_seconds' => 2,
        'outlier_k' => 1.5,
        'schemes' => [],
        'sampling_interval_seconds' => 300,
        'randomised' => true,
        'demand_per_hour' => null,
        'smed_elements' => [],
        'changeovers_per_year' => null,
        'downtime_cost_per_hour' => null,
        'stations' => [],
        'element_stations' => [],
        'available_minutes_per_period' => null,
        'demand_per_period' => null,
        'precedence_mode' => 'sequence',
        'precedence' => [],
        'time_basis' => 'standard',
        'ideal_cycle_time_s' => null,
        'ideal_rate_per_hour' => null,
        'oee_target' => 0.85,
    ];

    public const ELEMENT_KEY = '/^(node|element):[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

    /** Kept for callers that predate the registry. */
    public const DEFAULTS = self::ALL_DEFAULTS;

    /** @return list<string> */
    public static function keys(string $method): array
    {
        $keys = MethodologyRegistry::get($method)->settings();

        return $keys ?: array_keys(self::ALL_DEFAULTS);
    }

    /** @return array<string, mixed> */
    public static function defaults(string $method): array
    {
        return array_intersect_key(self::ALL_DEFAULTS, array_flip(self::keys($method)));
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $current
     * @return array<string, mixed>
     */
    public static function validate(string $method, array $input, array $current = []): array
    {
        $allowed = self::keys($method);
        $rules = array_intersect_key([
            'rating_enabled' => ['sometimes', 'boolean'],
            'rating_method' => ['sometimes', 'in:none,per_observation,study_level'],
            'rating_scale' => ['sometimes', 'in:100_normal'],
            'study_rating' => ['sometimes', 'integer', 'min:30', 'max:200'],
            'allowance_method' => ['sometimes', 'in:percent,fixed_seconds,none'],
            'allowance_percent' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'allowance_seconds' => ['sometimes', 'numeric', 'min:0', 'max:86400'],
            'element_allowances' => ['sometimes', 'array', 'max:500'],
            'accuracy_target' => ['sometimes', 'numeric', 'min:0.01', 'max:0.5'],
            'confidence' => ['sometimes', 'in:0.9,0.90,0.95,0.99'],
            'timing_tolerance_seconds' => ['sometimes', 'numeric', 'min:0.5', 'max:60'],
            'outlier_k' => ['sometimes', 'numeric', 'min:1', 'max:5'],
            'schemes' => ['sometimes', 'array:motion,value_class,delay_reason,observation_type,sampling_category,equipment_state'],
            'sampling_interval_seconds' => ['sometimes', 'integer', 'min:30', 'max:7200'],
            'randomised' => ['sometimes', 'boolean'],
            'demand_per_hour' => ['sometimes', 'nullable', 'numeric', 'min:0.001', 'max:1000000'],
            'smed_elements' => ['sometimes', 'array', 'max:500'],
            'changeovers_per_year' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:100000'],
            'downtime_cost_per_hour' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:100000000'],
            'stations' => ['sometimes', 'array', 'max:100'],
            'element_stations' => ['sometimes', 'array', 'max:500'],
            'available_minutes_per_period' => ['sometimes', 'nullable', 'numeric', 'min:1', 'max:100000'],
            'demand_per_period' => ['sometimes', 'nullable', 'numeric', 'min:0.001', 'max:100000000'],
            'precedence_mode' => ['sometimes', 'in:sequence,free,custom'],
            'precedence' => ['sometimes', 'array', 'max:500'],
            'time_basis' => ['sometimes', 'in:standard,observed'],
            'ideal_cycle_time_s' => ['sometimes', 'nullable', 'numeric', 'min:0.0001', 'max:86400'],
            'ideal_rate_per_hour' => ['sometimes', 'nullable', 'numeric', 'min:0.001', 'max:100000000'],
            'oee_target' => ['sometimes', 'numeric', 'min:0.05', 'max:1'],
        ], array_flip($allowed));
        if (isset($rules['smed_elements'])) {
            $rules += [
                'smed_elements.*' => ['array'],
                'smed_elements.*.type' => ['nullable', 'in:internal,external'],
                'smed_elements.*.action' => ['sometimes', 'in:keep,externalize,eliminate,reduce'],
                'smed_elements.*.reduction_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
                'smed_elements.*.note' => ['nullable', 'string', 'max:500'],
            ];
        }
        if (isset($rules['stations'])) {
            $rules += [
                'stations.*' => ['array'],
                'stations.*.code' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9._-]+$/', 'distinct'],
                'stations.*.name' => ['required', 'string', 'max:100'],
                'element_stations.*' => ['nullable', 'string', 'max:20'],
                'precedence.*' => ['array', 'max:50'],
                'precedence.*.*' => ['string', 'regex:'.self::ELEMENT_KEY],
            ];
        }
        if (isset($rules['element_allowances'])) {
            $rules['element_allowances.*'] = ['numeric', 'min:0', 'max:86400'];
        }
        if (isset($rules['schemes'])) {
            $rules['schemes.*'] = ['nullable', 'uuid', TenantRule::exists('classification_schemes')];
        }

        $unknown = array_diff(array_keys($input), $allowed);
        if ($unknown) {
            throw ValidationException::withMessages(['settings' => ['Not a setting of the '.MethodologyRegistry::get($method)->name().' methodology: '.implode(', ', $unknown).'.']]);
        }

        $prefixed = [];
        foreach ($rules as $k => $r) {
            $prefixed["settings.{$k}"] = $r;
        }
        $v = Validator::make(['settings' => $input], $prefixed);
        if ($v->fails()) {
            throw new ValidationException($v);
        }

        if (isset($input['element_allowances'])) {
            foreach ($input['element_allowances'] as $id => $value) {
                if (! \Illuminate\Support\Str::isUuid((string) $id)) {
                    throw ValidationException::withMessages(['settings.element_allowances' => ['Element allowances are keyed by process element id.']]);
                }
            }
        }

        foreach (['smed_elements', 'element_stations', 'precedence'] as $map) {
            foreach (array_keys((array) ($input[$map] ?? [])) as $k) {
                if (! preg_match(self::ELEMENT_KEY, (string) $k)) {
                    throw ValidationException::withMessages(["settings.{$map}" => ['Keyed by element key (node:{id} or element:{id}).']]);
                }
            }
        }
        if (isset($input['smed_elements'])) {
            foreach ($input['smed_elements'] as $k => $p) {
                if (($p['action'] ?? null) === 'reduce' && ! isset($p['reduction_pct'])) {
                    throw ValidationException::withMessages(['settings.smed_elements' => ['Give the expected reduction (%) for elements marked “reduce”.']]);
                }
            }
        }

        // rating_method and rating_enabled describe the same choice; keep them in step.
        if (in_array('rating_method', $allowed, true)) {
            if (array_key_exists('rating_method', $input)) {
                $input['rating_enabled'] = $input['rating_method'] !== 'none';
            } elseif (array_key_exists('rating_enabled', $input)) {
                $input['rating_method'] = $input['rating_enabled'] ? 'per_observation' : 'none';
            }
        }

        $merged = array_replace(self::defaults($method), array_intersect_key($current, array_flip($allowed)), $input);
        if (($merged['allowance_method'] ?? 'percent') === 'percent' && isset($merged['element_allowances'])) {
            foreach ($merged['element_allowances'] as $id => $value) {
                if ($value > 100) {
                    throw ValidationException::withMessages(['settings.element_allowances' => ['Percentage allowances cannot exceed 100.']]);
                }
            }
        }
        if (isset($merged['element_stations']) && $merged['element_stations'] !== []) {
            $codes = array_column($merged['stations'] ?? [], 'code');
            $unknown = array_diff(array_filter(array_values($merged['element_stations']), fn ($c) => $c !== null), $codes);
            if ($unknown) {
                throw ValidationException::withMessages(['settings.element_stations' => ['Unknown station: '.implode(', ', array_unique($unknown)).'. Add it to the stations first.']]);
            }
            $merged['element_stations'] = array_filter($merged['element_stations'], fn ($c) => $c !== null);
        }
        if (! empty($merged['precedence']) && self::hasCycle($merged['precedence'])) {
            throw ValidationException::withMessages(['settings.precedence' => ['The precedence contains a loop: a task cannot (indirectly) come before itself.']]);
        }
        foreach (['allowance_percent', 'allowance_seconds', 'accuracy_target', 'confidence', 'timing_tolerance_seconds', 'outlier_k'] as $num) {
            if (isset($merged[$num])) {
                $merged[$num] = (float) $merged[$num];
            }
        }

        return array_intersect_key($merged, self::defaults($method));
    }

    /** @param array<string, list<string>> $graph */
    private static function hasCycle(array $graph): bool
    {
        $state = [];
        $visit = function (string $n) use (&$visit, &$state, $graph): bool {
            if (($state[$n] ?? 0) === 1) {
                return true;
            }
            if (($state[$n] ?? 0) === 2) {
                return false;
            }
            $state[$n] = 1;
            foreach ((array) ($graph[$n] ?? []) as $p) {
                if ($visit((string) $p)) {
                    return true;
                }
            }
            $state[$n] = 2;

            return false;
        };
        foreach (array_keys($graph) as $n) {
            if ($visit((string) $n)) {
                return true;
            }
        }

        return false;
    }
}
