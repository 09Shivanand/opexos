<?php

namespace App\Support\Exceptions;

use RuntimeException;

/**
 * Thrown when tenant-owned data is accessed without a bound tenant. This is a programming
 * error (fail closed) - it must never be caught and ignored.
 */
final class MissingTenantContext extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Tenant-owned data was accessed without a tenant context.');
    }
}
