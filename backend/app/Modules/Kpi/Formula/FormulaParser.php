<?php

namespace App\Modules\Kpi\Formula;

/**
 * Safe KPI formula language: tokenizer + recursive-descent parser producing a small AST.
 * Nothing is ever executed as code; only whitelisted variables and functions exist.
 *
 *   expr       := comparison
 *   comparison := additive (( '<' | '<=' | '>' | '>=' | '==' | '!=' ) additive)?
 *   additive   := term (( '+' | '-' ) term)*
 *   term       := unary (( '*' | '/' ) unary)*
 *   unary      := '-' unary | primary
 *   primary    := NUMBER | IDENT | IDENT '(' [expr (',' expr)*] ')' | '(' expr ')'
 */
final class FormulaParser
{
    /** Scalar variables (time in seconds, shares as fractions 0..1). */
    public const VARIABLES = [
        'observation_count' => 'Number of valid observations',
        'observed_time' => 'Total observed time (s)',
        'cycle_time' => 'Average cycle time (s) — all elements of one cycle added up',
        'cycle_count' => 'Number of complete cycles observed',
        'touch_time' => 'Average value-adding + business-value-adding time per cycle (s)',
        'va_time' => 'Total value-adding time (s)',
        'bva_time' => 'Total business-value-adding time (s)',
        'nva_time' => 'Total non-value-adding time (s)',
        'wait_time' => 'Total waiting time incl. delays (s)',
        'walk_time' => 'Total walking time (s)',
        'search_time' => 'Total searching time (s)',
        'idle_time' => 'Total idle time (s)',
        'delay_time' => 'Total time with a delay reason (s)',
        'quantity' => 'Total quantity produced/handled',
        'batch_duration' => 'Average duration of completed batches in the study (s)',
        'process_duration' => 'Elapsed time from first to last observation (s)',
        'standard_time' => 'Sum of element standard times (s)',
        'operator_count' => 'Distinct operators observed',
        'equipment_count' => 'Distinct equipment observed',
        'sample_count' => 'Work-sampling observations',
        'working_share' => 'Share of work-sampling observations classed as working (0–1)',
        'median_cycle_time' => 'Median cycle time (s) of complete cycles',
        'productive_share' => 'Work sampling: productive share (0–1)',
        'support_share' => 'Work sampling: support share — documentation, setup, inspection, walking … (0–1)',
        'idle_share' => 'Work sampling: idle share (0–1)',
        'sampled_waiting_share' => 'Work sampling: waiting share (0–1)',
        'utilisation' => 'Work sampling: busy share = productive + support (0–1)',
        'distance' => 'Total distance recorded (m)',
        'distance_per_cycle' => 'Average distance per cycle (m)',
        'case_count' => 'Process study: number of cases observed',
        'lead_time' => 'Process study: average lead time per case (s)',
        'processing_time' => 'Process study: average processing time per case (s)',
        'process_waiting_time' => 'Process study: average waiting time per case (s)',
        'handoff_count' => 'Process study: average handoffs per case',
        'rework_count' => 'Process study: average rework occurrences per case',
        'process_efficiency' => 'Process study: processing time ÷ lead time (0–1)',
        'changeover_count' => 'SMED: changeovers observed',
        'changeover_time' => 'SMED: average time per changeover, all elements (s)',
        'internal_setup_time' => 'SMED: machine-stopped (internal) time per changeover today (s); unclassified counts as internal',
        'external_setup_time' => 'SMED: external time per changeover today (s)',
        'proposed_internal_setup_time' => 'SMED: internal time per changeover after the planned actions (s)',
        'internal_reduction_share' => 'SMED: planned reduction of internal time (0–1)',
        'takt_time' => 'Line balancing: takt — available time ÷ demand (s)',
        'line_cycle_time' => 'Line balancing: largest station load today (s)',
        'balance_efficiency' => 'Line balancing: work content ÷ (stations × largest load) today (0–1)',
        'station_count' => 'Line balancing: stations with work assigned today',
        'min_station_count' => 'Line balancing: theoretical minimum stations ⌈work content ÷ takt⌉',
        'line_capacity_per_hour' => 'Line balancing: units per hour the bottleneck station allows today',
        'availability' => 'OEE: run time ÷ planned production time (0–1)',
        'performance' => 'OEE: ideal cycle time × total units ÷ run time (0–1)',
        'quality_rate' => 'OEE: good units ÷ total units (0–1)',
        'oee' => 'OEE: availability × performance × quality (0–1)',
        'teep' => 'OEE: OEE × planned production time ÷ observed time (0–1)',
        'planned_production_time' => 'OEE: observed time minus planned stops and no-demand time (s)',
        'downtime' => 'OEE: breakdown and setup time (s)',
        'good_units' => 'OEE: good units counted',
        'reject_units' => 'OEE: rejected units counted',
        'mttr' => 'OEE: mean time to repair — average breakdown duration (s)',
        'mtbf' => 'OEE: mean time between failures — run time ÷ breakdowns (s)',
    ];

    /** Series variables (lists of numbers) for aggregate functions. */
    public const SERIES = [
        'durations' => 'Durations of the valid observations (s)',
        'cycle_times' => 'Total time of each complete cycle (s)',
        'lead_times' => 'Process study: lead time of each case (s)',
    ];

    /** name => [min args, max args] */
    public const FUNCTIONS = [
        'sum' => [1, 50], 'avg' => [1, 50], 'min' => [1, 50], 'max' => [1, 50], 'count' => [1, 50],
        'stddev' => [1, 50], 'median' => [1, 50], 'percentile' => [2, 2], 'ratio' => [2, 2],
        'round' => [1, 2], 'abs' => [1, 1], 'if' => [3, 3],
    ];

    /** @var list<array{type: string, value: string, col: int}> */
    private array $tokens = [];

    private int $pos = 0;

    /** @return array<string, mixed> AST */
    public static function parse(string $formula): array
    {
        if (strlen($formula) > 1000) {
            throw new FormulaError('Formula is too long (1000 characters maximum)');
        }
        $p = new self;
        $p->tokens = self::tokenize($formula);
        if ($p->tokens === []) {
            throw new FormulaError('Formula is empty');
        }
        $ast = $p->comparison(0);
        if ($p->pos < count($p->tokens)) {
            $t = $p->tokens[$p->pos];
            throw new FormulaError("Unexpected “{$t['value']}”", $t['col']);
        }

        return $ast;
    }

    /** @return list<array{type: string, value: string, col: int}> */
    public static function tokenize(string $s): array
    {
        $tokens = [];
        $i = 0;
        $n = strlen($s);
        while ($i < $n) {
            $c = $s[$i];
            if (ctype_space($c)) {
                $i++;

                continue;
            }
            $col = $i + 1;
            if (ctype_digit($c) || ($c === '.' && $i + 1 < $n && ctype_digit($s[$i + 1]))) {
                preg_match('/\G\d*\.?\d+(?:[eE][+-]?\d+)?/', $s, $m, 0, $i);
                $tokens[] = ['type' => 'num', 'value' => $m[0], 'col' => $col];
                $i += strlen($m[0]);

                continue;
            }
            if (ctype_alpha($c) || $c === '_') {
                preg_match('/\G[A-Za-z_][A-Za-z0-9_]*/', $s, $m, 0, $i);
                $tokens[] = ['type' => 'ident', 'value' => strtolower($m[0]), 'col' => $col];
                $i += strlen($m[0]);

                continue;
            }
            $two = substr($s, $i, 2);
            if (in_array($two, ['<=', '>=', '==', '!='], true)) {
                $tokens[] = ['type' => 'op', 'value' => $two, 'col' => $col];
                $i += 2;

                continue;
            }
            if (str_contains('+-*/(),<>', $c)) {
                $tokens[] = ['type' => in_array($c, ['(', ')', ','], true) ? $c : 'op', 'value' => $c, 'col' => $col];
                $i++;

                continue;
            }
            throw new FormulaError("Character “{$c}” is not allowed", $col);
        }

        return $tokens;
    }

    /** @return array<string, mixed> */
    private function comparison(int $depth): array
    {
        $this->guardDepth($depth);
        $left = $this->additive($depth);
        $t = $this->peek();
        if ($t && $t['type'] === 'op' && in_array($t['value'], ['<', '<=', '>', '>=', '==', '!='], true)) {
            $this->pos++;

            return ['op' => $t['value'], 'left' => $left, 'right' => $this->additive($depth + 1)];
        }

        return $left;
    }

    /** @return array<string, mixed> */
    private function additive(int $depth): array
    {
        $node = $this->term($depth);
        while (($t = $this->peek()) && $t['type'] === 'op' && in_array($t['value'], ['+', '-'], true)) {
            $this->pos++;
            $node = ['op' => $t['value'], 'left' => $node, 'right' => $this->term($depth + 1)];
        }

        return $node;
    }

    /** @return array<string, mixed> */
    private function term(int $depth): array
    {
        $node = $this->unary($depth);
        while (($t = $this->peek()) && $t['type'] === 'op' && in_array($t['value'], ['*', '/'], true)) {
            $this->pos++;
            $node = ['op' => $t['value'], 'left' => $node, 'right' => $this->unary($depth + 1)];
        }

        return $node;
    }

    /** @return array<string, mixed> */
    private function unary(int $depth): array
    {
        $this->guardDepth($depth);
        $t = $this->peek();
        if ($t && $t['type'] === 'op' && $t['value'] === '-') {
            $this->pos++;

            return ['op' => 'neg', 'arg' => $this->unary($depth + 1)];
        }

        return $this->primary($depth);
    }

    /** @return array<string, mixed> */
    private function primary(int $depth): array
    {
        $t = $this->peek() ?? throw new FormulaError('Formula ends unexpectedly');
        $this->pos++;

        if ($t['type'] === 'num') {
            return ['num' => (float) $t['value']];
        }
        if ($t['type'] === '(') {
            $inner = $this->comparison($depth + 1);
            $this->expect(')');

            return $inner;
        }
        if ($t['type'] === 'ident') {
            $next = $this->peek();
            if ($next && $next['type'] === '(') {
                if (! isset(self::FUNCTIONS[$t['value']])) {
                    throw new FormulaError("Unknown function “{$t['value']}”", $t['col']);
                }
                $this->pos++;
                $args = [];
                if (($this->peek()['type'] ?? null) !== ')') {
                    do {
                        $args[] = $this->comparison($depth + 1);
                    } while ($this->accept(','));
                }
                $this->expect(')');
                [$min, $max] = self::FUNCTIONS[$t['value']];
                if (count($args) < $min || count($args) > $max) {
                    throw new FormulaError("“{$t['value']}” takes ".($min === $max ? $min : "{$min} to {$max}").' argument(s)', $t['col']);
                }

                return ['fn' => $t['value'], 'args' => $args];
            }
            if (isset(self::VARIABLES[$t['value']]) || isset(self::SERIES[$t['value']])) {
                return ['var' => $t['value']];
            }
            throw new FormulaError("Unknown variable “{$t['value']}”", $t['col']);
        }

        throw new FormulaError("Unexpected “{$t['value']}”", $t['col']);
    }

    /** @return array{type: string, value: string, col: int}|null */
    private function peek(): ?array
    {
        return $this->tokens[$this->pos] ?? null;
    }

    private function accept(string $type): bool
    {
        if (($this->peek()['type'] ?? null) === $type) {
            $this->pos++;

            return true;
        }

        return false;
    }

    private function expect(string $type): void
    {
        $t = $this->peek();
        if (($t['type'] ?? null) !== $type) {
            // At the end of the formula, point just past the last token.
            $last = end($this->tokens);
            $col = $t['col'] ?? ($last ? $last['col'] + mb_strlen($last['value']) : 1);
            throw new FormulaError($t ? "Expected “{$type}”" : "Expected “{$type}” before the end of the formula", $col);
        }
        $this->pos++;
    }

    private function guardDepth(int $depth): void
    {
        if ($depth > 40) {
            throw new FormulaError('Formula is nested too deeply');
        }
    }

    /** @param array<string, mixed> $ast @return list<string> variables referenced */
    public static function variables(array $ast): array
    {
        $out = [];
        $walk = function (array $n) use (&$walk, &$out) {
            if (isset($n['var'])) {
                $out[$n['var']] = true;
            }
            foreach (['left', 'right', 'arg'] as $k) {
                if (isset($n[$k])) {
                    $walk($n[$k]);
                }
            }
            foreach ($n['args'] ?? [] as $a) {
                $walk($a);
            }
        };
        $walk($ast);

        return array_keys($out);
    }
}
