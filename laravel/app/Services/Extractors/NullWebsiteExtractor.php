<?php

namespace App\Services\Extractors;

use App\Contracts\WebsiteExtractorInterface;

class NullWebsiteExtractor implements WebsiteExtractorInterface
{
    public function extract(string $url, string $pageText, string $subjectType): array
    {
        return [
            'fields' => [],
            'confidence' => 0,
            'evidence_snippet' => null,
        ];
    }
}
