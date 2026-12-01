<?php

namespace App\Modules\Intelligence\Support;

final class AiResponse
{
    /** @param array<string, mixed>|null $output parsed JSON, null when the reply was not JSON */
    public function __construct(
        public readonly ?array $output,
        public readonly string $raw,
        public readonly int $tokensIn,
        public readonly int $tokensOut,
        public readonly string $model,
    ) {}

    public static function fromText(string $text, int $in, int $out, string $model): self
    {
        $json = trim($text);
        // Models sometimes wrap JSON in a fenced block; accept that, nothing looser.
        if (preg_match('/^```(?:json)?\s*(.*?)\s*```$/s', $json, $m)) {
            $json = $m[1];
        }
        $decoded = json_decode($json, true);

        return new self(is_array($decoded) ? $decoded : null, $text, $in, $out, $model);
    }
}
