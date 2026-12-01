<?php

namespace App\Support\Exceptions;

use RuntimeException;

/**
 * A business rule prevented the operation (rendered as HTTP 409 with a machine-readable code).
 */
class DomainRuleViolation extends RuntimeException
{
    public function __construct(string $message, public readonly string $errorCode = 'conflict')
    {
        parent::__construct($message);
    }
}
