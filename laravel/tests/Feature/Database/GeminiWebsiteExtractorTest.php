<?php

namespace Tests\Feature\Database;

use App\Models\Jurisdiction;
use App\Models\VerificationFlag;
use App\Services\Extractors\GeminiWebsiteExtractor;
use App\Services\WebsiteVerificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GeminiWebsiteExtractorTest extends TestCase
{
    use RefreshDatabase;

    public function test_scan_jurisdiction_extracts_via_gemini_and_queues_flags(): void
    {
        $jurisdiction = Jurisdiction::factory()->create([
            'name' => 'Diocese of Dallas',
            'bishop' => 'Old Bishop',
            'phone' => '214-528-2240',
            'website' => 'https://dallascatholic.org',
        ]);

        Http::fake([
            'https://dallascatholic.org' => Http::response('<html><body>Most Rev. Edward J. Burns - (214) 528-2240</body></html>', 200),
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => json_encode([
                                'fields' => [
                                    'bishop' => 'Most Rev. Edward J. Burns',
                                    'phone' => '214-528-2240',
                                    'secondary_email' => 'info@cathdal.org',
                                ],
                                'confidence' => 94,
                                'evidence_snippet' => 'Most Rev. Edward J. Burns',
                            ]),
                        ]],
                    ],
                ]],
            ], 200),
        ]);

        $extractor = new GeminiWebsiteExtractor(apiKey: 'fake-test-key');
        $service = new WebsiteVerificationService($extractor);

        $result = $service->scanJurisdiction($jurisdiction);

        $this->assertFalse($result['skipped']);
        $this->assertSame(2, $result['flags_created']);
        $this->assertSame(2, VerificationFlag::pending()->count());

        // Second scan on identical HTML skips the LLM call entirely
        $second = $service->scanJurisdiction($jurisdiction);
        $this->assertTrue($second['skipped']);
        $this->assertSame(0, $second['flags_created']);
    }
}
