<?php

namespace App\Services\Ai;

use App\Contracts\AiJsonClient;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Talks to an Ollama endpoint: Ollama Cloud by default (https://ollama.com with a
 * Bearer API key, pay-as-you-go), or a local daemon if OLLAMA_BASE_URL points at
 * http://127.0.0.1:11434. Same /api/chat contract for both.
 */
class OllamaJsonClient implements AiJsonClient
{
    public function __construct(
        private readonly string $baseUrl = 'https://ollama.com',
        private readonly ?string $apiKey = null,
        private readonly string $model = 'gemma4:31b',
        private readonly int $timeout = 60,
        private readonly int $maxTokens = 1024,
    ) {
        ModelProvenance::assertAllowed($this->model);
    }

    public function configured(): bool
    {
        if (trim($this->baseUrl) === '') {
            return false;
        }

        // Ollama Cloud (ollama.com) requires an API key; a local daemon does not.
        if (str_contains(strtolower($this->baseUrl), 'ollama.com')) {
            return ! empty($this->apiKey);
        }

        return true;
    }

    public function json(string $prompt, array|string|null $format = 'json', ?int $timeout = null): mixed
    {
        if (! $this->configured()) {
            throw new RuntimeException(
                'Ollama is not configured. Set OLLAMA_BASE_URL and OLLAMA_MODEL (plus OLLAMA_API_KEY for Ollama Cloud) '
                .'in .env, or switch AI_VERIFICATION_DRIVER=null.'
            );
        }

        $request = Http::timeout($timeout ?? $this->timeout)->acceptJson();
        if (! empty($this->apiKey)) {
            $request = $request->withToken($this->apiKey);
        }

        $response = $request->post(rtrim($this->baseUrl, '/').'/api/chat', [
            'model' => $this->model,
            'messages' => [
                ['role' => 'user', 'content' => $prompt],
            ],
            'stream' => false,
            'think' => false,
            'format' => $format ?? 'json',
            'options' => [
                'temperature' => 0,
                'num_predict' => $this->maxTokens,
            ],
        ]);

        if (! $response->successful()) {
            throw new RuntimeException("Ollama request failed ({$response->status()}): {$response->body()}");
        }

        $content = (string) data_get($response->json(), 'message.content', '');

        return self::decodeJsonContent($content);
    }

    /**
     * Decode a model response that may be wrapped in markdown fences or prose.
     */
    public static function decodeJsonContent(string $content): mixed
    {
        $cleaned = trim((string) preg_replace('/^```(?:json)?\s*|\s*```$/is', '', trim($content)));
        $decoded = json_decode($cleaned, true);
        if (is_array($decoded)) {
            return $decoded;
        }

        // Some models add a sentence before or after the JSON value; try the first bracketed block.
        if (preg_match('/(\{.*\}|\[.*\])/s', $cleaned, $matches)) {
            $decoded = json_decode($matches[1], true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        return null;
    }
}
