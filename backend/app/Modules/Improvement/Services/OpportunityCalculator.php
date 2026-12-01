<?php

namespace App\Modules\Improvement\Services;


/**
 * Opportunity formulas (estimates only):
 *
 *   labour    time saved per occurrence (s) × occurrences per year × labour cost per hour ÷ 3600
 *   capacity  extra units per year × contribution margin per unit
 *   time      time saved per occurrence (s) × occurrences per year ÷ 3600  → hours per year
 *   custom    a stated value with a written basis
 */
final class OpportunityCalculator
{
    // Invalid input throws \InvalidArgumentException("field|message"); callers turn it into a validation error.

    public const INPUTS = [
        'labour' => ['time_saved_s', 'occurrences_per_year', 'labour_cost_per_hour'],
        'capacity' => ['extra_units_per_year', 'margin_per_unit'],
        'time' => ['time_saved_s', 'occurrences_per_year'],
        'custom' => ['value'],
    ];

    /**
     * @param  array<string, mixed>  $inputs
     * @return array{value: float, unit: string|null, basis: string}
     */
    public static function compute(string $method, array $inputs, ?string $currency, ?string $customUnit = null, ?string $customBasis = null): array
    {
        foreach (self::INPUTS[$method] as $k) {
            if (! isset($inputs[$k]) || ! is_numeric($inputs[$k]) || $inputs[$k] < 0) {
                throw new \InvalidArgumentException("inputs.{$k}|Enter a number of zero or more.");
            }
        }
        $n = fn ($k) => (float) $inputs[$k];
        $fmt = fn (float $x) => rtrim(rtrim(number_format($x, 2, '.', ','), '0'), '.');

        return match ($method) {
            'labour' => [
                'value' => round($n('time_saved_s') * $n('occurrences_per_year') * $n('labour_cost_per_hour') / 3600, 2),
                'unit' => $currency ? "{$currency}/year" : 'per year',
                'basis' => "{$fmt($n('time_saved_s'))} s saved × {$fmt($n('occurrences_per_year'))} times a year × {$fmt($n('labour_cost_per_hour'))} ".($currency ?? '').' per labour hour ÷ 3600',
            ],
            'capacity' => [
                'value' => round($n('extra_units_per_year') * $n('margin_per_unit'), 2),
                'unit' => $currency ? "{$currency}/year" : 'per year',
                'basis' => "{$fmt($n('extra_units_per_year'))} extra units a year × {$fmt($n('margin_per_unit'))} ".($currency ?? '').' contribution margin per unit',
            ],
            'time' => [
                'value' => round($n('time_saved_s') * $n('occurrences_per_year') / 3600, 2),
                'unit' => 'hours/year',
                'basis' => "{$fmt($n('time_saved_s'))} s saved × {$fmt($n('occurrences_per_year'))} times a year ÷ 3600",
            ],
            'custom' => [
                'value' => round($n('value'), 2),
                'unit' => $customUnit ?: ($currency ? "{$currency}/year" : null),
                'basis' => $customBasis ?: throw new \InvalidArgumentException('basis|Explain how the custom value was estimated.'),
            ],
        };
    }
}
