<?php

namespace App\Modules\Intelligence\Support;

use App\Support\Exceptions\DomainRuleViolation;

/** An AI request that was refused or whose output was rejected; carries the API error code. */
final class AiRejected extends DomainRuleViolation
{
    public function __construct(string $message, string $code, public readonly int $status = 409, public readonly ?string $interactionId = null)
    {
        parent::__construct($message, $code);
    }
}
