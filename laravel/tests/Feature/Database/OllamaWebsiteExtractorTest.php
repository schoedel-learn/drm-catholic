<?php

namespace Tests\Feature\Database;

use App\Models\Jurisdiction;
use App\Models\VerificationFlag;
use App\Services\Ai\OllamaJsonClient;
use App\Services\Extractors\OllamaWebsiteExtractor;
use App\Services\WebsiteVerificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OllamaWebsiteExtractorTest extends TestCase
{
    use RefreshDatabase;

    public function test_scan_jurisdiction_extracts_via_ollama_and_queues_flags(): void
    {
        $jurisdiction = Jurisdiction::factory()->create([
            'name' => 'Diocese of Dallas',
            'bishop' => 'Old Bishop',
            'phone' => '214-528-2240',
            'website' => 'https://dallascatholic.org',
        ]);

        Http::fake([
            'https://dallascatholic.org' => Http::response('<html><body>Most Rev. Edward J. Burns - (214) 528-2240</body></html>', 200),
            'http://127.0.0.1:11434/api/chat' => Http::response([
                'model' => 'gemma4:31b',
                'message' => [
                    'role' => 'assistant',
                    'content' => json_encode([
                        'fields' => [
                            'bishop' => 'Most Rev. Edward J. Burns',
                            'phone' => '214-528-2240',
                            'secondary_email' => 'info@cathdal.org',
                        ],
                        'confidence' => 94,
                        'evidence_snippet' => 'Most Rev. Edward J. Burns',
                    ]),
                ],
                'done' => true,
            ], 200),
        ]);

        $client = new OllamaJsonClient(
            baseUrl: 'http://127.0.0.1:11434',
            model: 'gemma4:31b',
        );
        $service = new WebsiteVerificationService(new OllamaWebsiteExtractor($client));

        $result = $service->scanJurisdiction($jurisdiction);

        $this->assertFalse($result['skipped']);
        $this->assertSame(2, $result['flags_created']);
        $this->assertSame(2, VerificationFlag::pending()->count());

        Http::assertSent(function ($request) {
            if (! str_ends_with($request->url(), '/api/chat')) {
                return true;
            }

            return $request['model'] === 'gemma4:31b'
                && $request['stream'] === false
                && $request['think'] === false
                && $request['format']['type'] === 'object'
                && ! $request->hasHeader('Authorization');
        });

        // Second scan on identical HTML skips the LLM call entirely
        $second = $service->scanJurisdiction($jurisdiction);
        $this->assertTrue($second['skipped']);
        $this->assertSame(0, $second['flags_created']);
    }

    public function test_cloud_endpoint_sends_bearer_key_and_strips_markdown_fences(): void
    {
        Http::fake([
            'https://ollama.com/api/chat' => Http::response([
                'message' => [
                    'role' => 'assistant',
                    'content' => "```json\n{\"fields\":{\"bishop\":\"Most Rev. Edward J. Burns\"},\"confidence\":90}\n```",
                ],
            ], 200),
        ]);

        $client = new OllamaJsonClient(
            baseUrl: 'https://ollama.com',
            apiKey: 'test-ollama-key',
            model: 'gemma4:31b',
        );

        $extractor = new OllamaWebsiteExtractor($client);
        $result = $extractor->extract('https://dallascatholic.org', 'Most Rev. Edward J. Burns', 'jurisdiction');

        $this->assertSame('Most Rev. Edward J. Burns', $result['fields']['bishop']);
        $this->assertSame(90, $result['confidence']);

        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer test-ollama-key'));
    }

    public function test_cloud_endpoint_without_key_is_not_configured(): void
    {
        $client = new OllamaJsonClient(baseUrl: 'https://ollama.com', apiKey: null, model: 'gemma4:31b');

        $this->assertFalse($client->configured());
        $this->expectException(\RuntimeException::class);
        $client->json('ping');
    }

    public function test_non_configured_endpoint_raises_clear_error(): void
    {
        $extractor = new OllamaWebsiteExtractor(new OllamaJsonClient(baseUrl: '', model: 'gemma4:31b'));

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Ollama is not configured');

        $extractor->extract('https://example.org', 'text', 'jurisdiction');
    }
}
