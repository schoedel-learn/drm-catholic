<?php

namespace App\Services\Extractors;

use App\Contracts\WebsiteExtractorInterface;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class GeminiWebsiteExtractor implements WebsiteExtractorInterface
{
    public function __construct(
        private readonly ?string $apiKey,
        private readonly string $model = 'gemini-4-hydrogen',
        private readonly string $baseUrl = 'https://generativelanguage.googleapis.com/v1beta',
        private readonly int $timeout = 20,
        private readonly string $apiMode = 'interactions',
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
            'Return ONLY valid JSON (no markdown fences) with this shape:',
            '{"fields":{"bishop":string|null,"email":string|null,"secondary_email":string|null,"phone":string|null,"secondary_phone":string|null,"website":string|null,"address":{"street":string|null,"street2":string|null,"city":string|null,"state":string|null,"zip":string|null}|null},"confidence":0-100,"evidence_snippet":string|null}',
            'Page text:',
            $pageText,
        ]);

        if ($this->apiMode === 'generate_content') {
            $endpoint = rtrim($this->baseUrl, '/')."/models/{$this->model}:generateContent";
            $response = Http::timeout($this->timeout)
                ->withHeaders(['x-goog-api-key' => $this->apiKey])
                ->post($endpoint, [
                    'contents' => [
                        ['parts' => [['text' => $prompt]]],
                    ],
                    'generationConfig' => [
                        'temperature' => 0,
                        'responseMimeType' => 'application/json',
                    ],
                ]);
        } else {
            $endpoint = rtrim($this->baseUrl, '/').'/interactions';
            $response = Http::timeout($this->timeout)
                ->withHeaders(['x-goog-api-key' => $this->apiKey])
                ->post($endpoint, [
                    'model' => $this->model,
                    'input' => $prompt,
                ]);
        }

        if (! $response->successful()) {
            throw new RuntimeException("Gemini API request failed ({$response->status()}): {$response->body()}");
        }

        $json = $response->json();
        $rawText = (string) (
            data_get($json, 'candidates.0.content.parts.0.text')
            ?? data_get($json, 'outputs.0.text')
            ?? data_get($json, 'output.0.content.0.text')
            ?? '{}'
        );

        // Strip optional markdown code fences if returned by the model
        $cleaned = trim((string) preg_replace('/^```(?:json)?\s*|\s*```$/is', '', trim($rawText)));
        $decoded = json_decode($cleaned, true);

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
