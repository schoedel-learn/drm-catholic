<?php

namespace App\Services\Extractors;

use App\Contracts\WebsiteExtractorInterface;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class GeminiWebsiteExtractor implements WebsiteExtractorInterface
{
    public function __construct(
        private readonly ?string $apiKey,
        private readonly string $model = 'gemini-2.0-flash',
        private readonly string $baseUrl = 'https://generativelanguage.googleapis.com/v1beta',
        private readonly int $timeout = 20,
    ) {}

    public function extract(string $url, string $pageText, string $subjectType): array
    {
        if (! $this->apiKey) {
            throw new RuntimeException('GEMINI_API_KEY is not configured. Set it in .env or switch AI_VERIFICATION_DRIVER=null.');
        }

        $prompt = implode("\n", [
            "You are verifying official contact and leadership records for a Catholic {$subjectType}.",
            "Source URL: {$url}",
            'Extract ONLY values explicitly stated in the text below. Omit any field not clearly present (use null). Never guess.',
            'Return strict JSON with this shape:',
            '{"fields":{"bishop":string|null,"email":string|null,"secondary_email":string|null,"phone":string|null,"secondary_phone":string|null,"website":string|null,"address":{"street":string|null,"street2":string|null,"city":string|null,"state":string|null,"zip":string|null}|null},"confidence":0-100,"evidence_snippet":string|null}',
            'Page text:',
            $pageText,
        ]);

        $endpoint = rtrim($this->baseUrl, '/')."/models/{$this->model}:generateContent";

        $response = Http::timeout($this->timeout)
            ->withQueryParameters(['key' => $this->apiKey])
            ->post($endpoint, [
                'contents' => [
                    ['parts' => [['text' => $prompt]]],
                ],
                'generationConfig' => [
                    'temperature' => 0,
                    'responseMimeType' => 'application/json',
                ],
            ]);

        if (! $response->successful()) {
            throw new RuntimeException("Gemini API request failed ({$response->status()}): {$response->body()}");
        }

        $rawText = (string) data_get($response->json(), 'candidates.0.content.parts.0.text', '{}');
        $decoded = json_decode($rawText, true);

        if (! is_array($decoded)) {
            return ['fields' => [], 'confidence' => 0, 'evidence_snippet' => null];
        }

        $fields = is_array($decoded['fields'] ?? null) ? $decoded['fields'] : [];

        return [
            'fields' => array_filter($fields, fn ($v) => $v !== null && $v !== ''),
            'confidence' => max(0, min(100, (int) ($decoded['confidence'] ?? 75))),
            'evidence_snippet' => isset($decoded['evidence_snippet']) ? (string) $decoded['evidence_snippet'] : null,
        ];
    }
}
