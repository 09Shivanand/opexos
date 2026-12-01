<?php

namespace App\Modules\Intelligence\Providers;

use App\Modules\Intelligence\Support\AiProviderException;
use App\Modules\Intelligence\Support\AiRequest;
use App\Modules\Intelligence\Support\AiResponse;

/** Driver for any OpenAI-compatible chat-completions endpoint (OpenAI, Azure OpenAI gateways, vLLM...). */
final class OpenAiCompatibleProvider extends HttpProvider
{
    public function name(): string
    {
        return 'openai';
    }

    public function complete(AiRequest $request): AiResponse
    {
        $res = $this->post(rtrim($this->baseUrl ?: 'https://api.openai.com', '/').'/v1/chat/completions', [
            'Authorization' => 'Bearer '.$this->apiKey,
        ], [
            'model' => $this->model,
            'max_tokens' => $request->maxTokens,
            'temperature' => 0,
            'response_format' => ['type' => 'json_object'],
            'messages' => [
                ['role' => 'system', 'content' => $request->system],
                ['role' => 'user', 'content' => self::userMessage($request)],
            ],
        ]);
        $json = $res->json();
        $text = (string) ($json['choices'][0]['message']['content'] ?? '');
        if ($text === '') {
            throw new AiProviderException('The AI provider returned no text.', false);
        }

        return AiResponse::fromText($text, (int) ($json['usage']['prompt_tokens'] ?? 0), (int) ($json['usage']['completion_tokens'] ?? 0), (string) ($json['model'] ?? $this->model));
    }
}
