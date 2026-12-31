<?php

namespace App\Services;

use App\Models\Jurisdiction;
use App\Models\Organization;
use App\Models\VerificationFlag;

class WebsiteVerificationService
{
    /**
     * Compare extracted website data against a Jurisdiction record and create pending
     * VerificationFlag rows for any changed values.
     *
     * @param  array<string, string|array|null>  $extractedFields
     * @return array<int, VerificationFlag>
     */
    public function diffJurisdiction(
        Jurisdiction $jurisdiction,
        array $extractedFields,
        ?string $sourceUrl = null,
        ?string $evidenceSnippet = null,
        int $confidence = 80,
        ?string $contentHash = null
    ): array {
        return $this->diffRecord(
            subjectType: VerificationFlag::SUBJECT_JURISDICTION,
            subjectId: (string) $jurisdiction->id,
            jurisdictionId: (string) $jurisdiction->id,
            subjectLabel: $jurisdiction->name,
            currentAttributes: $jurisdiction->only(VerificationFlag::ALLOWED_FIELDS[VerificationFlag::SUBJECT_JURISDICTION]),
            extractedFields: $extractedFields,
            sourceUrl: $sourceUrl ?? $jurisdiction->website,
            evidenceSnippet: $evidenceSnippet,
            confidence: $confidence,
            contentHash: $contentHash,
        );
    }

    /**
     * Compare extracted website data against an Organization record and create pending
     * VerificationFlag rows for any changed values.
     *
     * @param  array<string, string|array|null>  $extractedFields
     * @return array<int, VerificationFlag>
     */
    public function diffOrganization(
        Organization $organization,
        array $extractedFields,
        ?string $sourceUrl = null,
        ?string $evidenceSnippet = null,
        int $confidence = 80,
        ?string $contentHash = null
    ): array {
        return $this->diffRecord(
            subjectType: VerificationFlag::SUBJECT_ORGANIZATION,
            subjectId: (string) $organization->id,
            jurisdictionId: (string) $organization->jurisdiction_id,
            subjectLabel: $organization->name,
            currentAttributes: $organization->only(VerificationFlag::ALLOWED_FIELDS[VerificationFlag::SUBJECT_ORGANIZATION]),
            extractedFields: $extractedFields,
            sourceUrl: $sourceUrl ?? $organization->website,
            evidenceSnippet: $evidenceSnippet,
            confidence: $confidence,
            contentHash: $contentHash,
        );
    }

    /**
     * @param  array<string, mixed>  $currentAttributes
     * @param  array<string, mixed>  $extractedFields
     * @return array<int, VerificationFlag>
     */
    private function diffRecord(
        string $subjectType,
        string $subjectId,
        ?string $jurisdictionId,
        string $subjectLabel,
        array $currentAttributes,
        array $extractedFields,
        ?string $sourceUrl,
        ?string $evidenceSnippet,
        int $confidence,
        ?string $contentHash
    ): array {
        $allowed = VerificationFlag::ALLOWED_FIELDS[$subjectType] ?? [];
        $created = [];

        foreach ($extractedFields as $field => $rawSuggested) {
            if (! in_array($field, $allowed, true) || $rawSuggested === null || $rawSuggested === '') {
                continue;
            }

            $current = $currentAttributes[$field] ?? null;
            $currentNormalized = is_array($current) ? json_encode($current) : trim((string) ($current ?? ''));
            $suggestedNormalized = is_array($rawSuggested) ? json_encode($rawSuggested) : trim((string) $rawSuggested);

            if (mb_strtolower($currentNormalized) === mb_strtolower($suggestedNormalized)) {
                continue;
            }

            $alreadyPending = VerificationFlag::query()
                ->pending()
                ->where('subject_type', $subjectType)
                ->where('subject_id', $subjectId)
                ->where('field_name', $field)
                ->where('suggested_value', $suggestedNormalized)
                ->exists();

            if ($alreadyPending) {
                continue;
            }

            $created[] = VerificationFlag::create([
                'jurisdiction_id' => $jurisdictionId,
                'subject_type' => $subjectType,
                'subject_id' => $subjectId,
                'subject_label' => $subjectLabel,
                'field_name' => $field,
                'current_value' => $currentNormalized !== '' ? $currentNormalized : null,
                'suggested_value' => $suggestedNormalized,
                'source_url' => $sourceUrl,
                'evidence_snippet' => $evidenceSnippet,
                'confidence' => max(0, min(100, $confidence)),
                'content_hash' => $contentHash,
                'status' => VerificationFlag::STATUS_PENDING,
            ]);
        }

        return $created;
    }
}
