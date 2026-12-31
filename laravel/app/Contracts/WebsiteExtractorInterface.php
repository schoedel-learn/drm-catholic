<?php

namespace App\Contracts;

interface WebsiteExtractorInterface
{
    /**
     * Extract structured contact and leadership fields from fetched website text.
     *
     * @return array{
     *     fields: array<string, string|array|null>,
     *     confidence: int,
     *     evidence_snippet: ?string
     * }
     */
    public function extract(string $url, string $pageText, string $subjectType): array;
}
