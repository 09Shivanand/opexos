<?php

namespace App\Modules\Intelligence\Providers;

use App\Modules\Intelligence\Contracts\AiProvider;
use App\Modules\Intelligence\Support\AiProviderException;
use App\Modules\Intelligence\Support\AiRequest;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/** Shared HTTP plumbing for real drivers: timeout, retry with backoff on 429/5xx. */
abstract class HttpProvider implements AiProvider
{
    public function __construct(protected readonly string $model, protected readonly ?string $apiKey, protected readonly ?string $baseUrl, protected readonly int $timeout, protected readonly int $retries) {}

    public function model(): string
    {
        return $this->model;
    }

    /** The user message: instructions followed by the referenced context as JSON. */
    protected static function userMessage(AiRequest $r): string
    {
        return $r->prompt."\n\n<context>\n".json_encode($r->context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)."\n</context>\n\n"
            ."Reply with one JSON object that satisfies this schema, and nothing else:\n".json_encode($r->schema, JSON_UNESCAPED_SLASHES);
    }

    /** @param array<string, string> $headers @param array<string, mixed> $body */
    protected function post(string $url, array $headers, array $body): Response
    {
        if (! $this->apiKey) {
            throw new AiProviderException('The AI provider has no API key configured.', false);
        }
        $attempt = 0;
        while (true) {
            $attempt++;
            try {
                $res = Http::withHeaders($headers)->timeout($this->timeout)->acceptJson()->post($url, $body);
            } catch (ConnectionException $e) {
                if ($attempt > $this->retries) {
                    throw new AiProviderException('The AI provider could not be reached.');
                }
                usleep(self::backoff($attempt));

                continue;
            }
            if ($res->successful()) {
                return $res;
            }
            $retryable = $res->status() === 429 || $res->status() >= 500;
            if (! $retryable || $attempt > $this->retries) {
                throw new AiProviderException("The AI provider answered HTTP {$res->status()}.", $retryable);
            }
            usleep(self::backoff($attempt, (int) $res->header('retry-after')));
        }
    }

    private static function backoff(int $attempt, int $retryAfter = 0): int
    {
        if (app()->runningUnitTests()) {
            return 0;
        }

        return $retryAfter > 0 ? min($retryAfter, 20) * 1_000_000 : (int) (250_000 * 2 ** ($attempt - 1) + random_int(0, 100_000));
    }
}
