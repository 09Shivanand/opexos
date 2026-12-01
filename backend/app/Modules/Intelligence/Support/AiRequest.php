<?php

namespace App\Modules\Intelligence\Support;

final class AiRequest
{
    /**
     * @param  array<string, mixed>  $context  referenced context (every fact carries a "ref")
     * @param  array<string, mixed>  $schema  JSON schema the output must satisfy
     */
    public function __construct(
        public readonly string $capability,
        public readonly string $promptVersion,
        public readonly string $system,
        public readonly string $prompt,
        public readonly array $context,
        public readonly array $schema,
        public readonly int $maxTokens = 2000,
    ) {}
}
