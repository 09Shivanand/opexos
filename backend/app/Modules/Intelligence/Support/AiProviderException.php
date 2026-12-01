<?php

namespace App\Modules\Intelligence\Support;

use RuntimeException;

final class AiProviderException extends RuntimeException
{
    public function __construct(string $message, public readonly bool $retryable = true)
    {
        parent::__construct($message);
    }
}
