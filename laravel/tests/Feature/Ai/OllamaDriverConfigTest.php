<?php

namespace Tests\Feature\Ai;

use App\Contracts\AiJsonClient;
use App\Contracts\WebsiteExtractorInterface;
use App\Services\Ai\NullAiJsonClient;
use App\Services\Ai\OllamaJsonClient;
use App\Services\Extractors\NullWebsiteExtractor;
use App\Services\Extractors\OllamaWebsiteExtractor;
use Tests\TestCase;

class OllamaDriverConfigTest extends TestCase
{
    public function test_default_driver_is_ollama_with_gemma4_and_non_ollama_cloud_key_required(): void
    {
        $this->assertSame('ollama', config('ai_verification.driver'));
        $this->assertSame('https://ollama.com', config('ai_verification.ollama.base_url'));
        $this->assertSame('gemma4:31b', config('ai_verification.ollama.model'));

        config()->set('ai_verification.ollama.api_key', null);
        $this->assertFalse(app(AiJsonClient::class)->configured());

        config()->set('ai_verification.ollama.api_key', 'test-ollama-key');
        $this->assertTrue(app(AiJsonClient::class)->configured());
    }

    public function test_ollama_driver_resolves_to_ollama_website_extractor(): void
    {
        config()->set('ai_verification.driver', 'ollama');

        $this->assertInstanceOf(OllamaWebsiteExtractor::class, app(WebsiteExtractorInterface::class));
    }

    public function test_null_driver_resolves_to_null_extractor(): void
    {
        config()->set('ai_verification.driver', 'null');

        $this->assertInstanceOf(NullWebsiteExtractor::class, app(WebsiteExtractorInterface::class));
        $this->assertFalse(app(AiJsonClient::class)->configured());
    }

    public function test_any_configured_model_name_is_accepted_without_a_provenance_guard(): void
    {
        $client = new OllamaJsonClient(
            baseUrl: 'https://ollama.com',
            apiKey: 'test-ollama-key',
            model: 'qwen3:14b',
        );

        $this->assertTrue($client->configured());
    }

    public function test_demo_mode_forces_ai_off_even_when_an_api_key_is_configured(): void
    {
        config()->set('demo.enabled', true);
        config()->set('ai_verification.driver', 'ollama');
        config()->set('ai_verification.ollama.base_url', 'https://ollama.com');
        config()->set('ai_verification.ollama.api_key', 'test-ollama-key');

        $this->assertInstanceOf(NullAiJsonClient::class, app(AiJsonClient::class));
        $this->assertFalse(app(AiJsonClient::class)->configured());
        $this->assertInstanceOf(NullWebsiteExtractor::class, app(WebsiteExtractorInterface::class));
    }

    public function test_json_decoder_handles_fences_and_prose(): void
    {
        $this->assertSame(
            ['bishop' => 'Most Rev. Edward J. Burns'],
            OllamaJsonClient::decodeJsonContent("```json\n{\"bishop\":\"Most Rev. Edward J. Burns\"}\n```")
        );

        $this->assertSame(
            ['ok' => true],
            OllamaJsonClient::decodeJsonContent('Here is the result: {"ok":true} — hope that helps!')
        );

        $this->assertNull(OllamaJsonClient::decodeJsonContent('not json at all'));
    }
}
