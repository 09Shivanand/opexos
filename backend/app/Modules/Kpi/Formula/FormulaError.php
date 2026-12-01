<?php

namespace App\Modules\Kpi\Formula;

use InvalidArgumentException;

final class FormulaError extends InvalidArgumentException
{
    public function __construct(string $message, public readonly ?int $column = null)
    {
        parent::__construct($column !== null ? "{$message} at column {$column}" : $message);
    }
}
