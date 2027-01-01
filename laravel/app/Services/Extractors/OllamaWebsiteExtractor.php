<?php

namespace App\Services\Extractors;

use App\Contracts\AiJsonClient;
use App\Contracts\WebsiteExtractorInterface;
use RuntimeException;

class OllamaWebsiteExtractor implements WebsiteExtractorInterface
{
    public function __construct(
        private readonly AiJsonClient $client,
    ) {}

    public function extract(string $url, string $pageText, string $subjectType): array
    {
        if (! $this->client->configured()) {
            throw new RuntimeException(
                'Ollama is not configured. Set OLLAMA_BASE_URL and OLLAMA_MODEL (plus OLLAMA_API_KEY for Ollama Cloud) '
                .'in .env, or switch AI_VERIFICATION_DRIVER=null.'
            );
        }

        $prompt = implode("\n", [
            "You are verifying official contact and leadership records for a Catholic {$subjectType}.",
            "Source URL: {$url}",
            'Extract ONLY values explicitly stated in the text below. Omit any field not clearly present (use null). Never guess.',
            'Return ONLY valid JSON (no markdown fences) matching the supplied schema with this shape:',
            '{"fields":{"bishop":string|null,"email":string|null,"secondary_email":string|null,"phone":string|null,"secondary_phone":string|null,"website":string|null,"address":{"street":string|null,"street2":string|null,"city":string|null,"state":string|null,"zip":string|null}|null},"confidence":0-100,"evidence_snippet":string|null}',
            'Page text:',
            $pageText,
        ]);

        $decoded = $this->client->json($prompt, self::schema());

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

    /**
     * JSON schema passed to Ollama's structured-output `format` parameter.
     *
     * @return array<string, mixed>
     */
    public static function schema(): array
    {
        $nullableString = ['type' => ['string', 'null']];

        return [
            'type' => 'object',
            'properties' => [
                'fields' => [
                    'type' => 'object',
                    'properties' => [
                        'bishop' => $nullableString,
                        'email' => $nullableString,
                        'secondary_email' => $nullableString,
                        'phone' => $nullableString,
                        'secondary_phone' => $nullableString,
                        'website' => $nullableString,
                        'address' => [
                            'type' => ['object', 'null'],
                            'properties' => [
                                'street' => $nullableString,
                                'street2' => $nullableString,
                                'city' => $nullableString,
                                'state' => $nullableString,
                                'zip' => $nullableString,
                            ],
                        ],
                    ],
                ],
                'confidence' => ['type' => 'integer'],
                'evidence_snippet' => $nullableString,
            ],
            'required' => ['fields', 'confidence'],
        ];
    }
}
