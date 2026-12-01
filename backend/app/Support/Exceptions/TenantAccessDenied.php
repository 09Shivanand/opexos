<?php

namespace App\Support\Exceptions;

use RuntimeException;

/**
 * The request may not act on the requested workspace (mismatch, suspended, inactive account).
 */
final class TenantAccessDenied extends RuntimeException
{
    public function __construct(string $message, public readonly string $errorCode)
    {
        parent::__construct($message);
    }
}
