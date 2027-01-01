<?php

namespace App\Services\Ai;

use App\Contracts\AiJsonClient;
use Illuminate\Support\Facades\Http;

/**
 * Legacy Google Gemini driver kept for compatibility. New deployments should use
 * the Ollama driver (local, free, or Ollama Cloud, pay-as-you-go).
 */
class GeminiJsonClient implements AiJsonClient
{
    public function __construct(
        private readonly ?string $apiKey = null,
        private readonly string $model = 'gemini-4-hydrogen',
        private readonly string $baseUrl = 'https://generativelanguage.googleapis.com/v1beta',
        private readonly int $timeout = 25,
    ) {}

    public function configured(): bool
    {
        return ! empty($this->apiKey);
    }

    public function json(string $prompt, array|string|null $format = 'json', ?int $timeout = null): mixed
    {
        if (! $this->apiKey) {
            return null;
        }

        try {
            $response = Http::timeout($timeout ?? $this->timeout)
                ->withHeaders(['x-goog-api-key' => $this->apiKey])
                ->post(rtrim($this->baseUrl, '/').'/interactions', [
                    'model' => $this->model,
                    'input' => $prompt,
                ]);

            if (! $response->successful()) {
                return null;
            }

            $json = $response->json();
            $rawText = (string) (
                data_get($json, 'outputs.0.text')
                ?? data_get($json, 'output.0.content.0.text')
                ?? data_get($json, 'candidates.0.content.parts.0.text')
                ?? ''
            );

            return OllamaJsonClient::decodeJsonContent($rawText);
        } catch (\Throwable) {
            return null;
        }
    }
}
