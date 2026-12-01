<?php

namespace App\Modules\Intelligence\Providers;

use App\Modules\Intelligence\Support\AiProviderException;
use App\Modules\Intelligence\Support\AiRequest;
use App\Modules\Intelligence\Support\AiResponse;

/** Anthropic Messages API driver. */
final class AnthropicProvider extends HttpProvider
{
    public function name(): string
    {
        return 'anthropic';
    }

    public function complete(AiRequest $request): AiResponse
    {
        $res = $this->post(rtrim($this->baseUrl ?: 'https://api.anthropic.com', '/').'/v1/messages', [
            'x-api-key' => (string) $this->apiKey,
            'anthropic-version' => '2023-06-01',
        ], [
            'model' => $this->model,
            'max_tokens' => $request->maxTokens,
            'temperature' => 0,
            'system' => $request->system,
            'messages' => [['role' => 'user', 'content' => self::userMessage($request)]],
        ]);
        $json = $res->json();
        $text = collect($json['content'] ?? [])->where('type', 'text')->pluck('text')->implode('');
        if ($text === '') {
            throw new AiProviderException('The AI provider returned no text.', false);
        }

        return AiResponse::fromText($text, (int) ($json['usage']['input_tokens'] ?? 0), (int) ($json['usage']['output_tokens'] ?? 0), (string) ($json['model'] ?? $this->model));
    }
}
