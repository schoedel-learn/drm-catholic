<?php

namespace Tests\Feature\Ai;

use App\Contracts\AiJsonClient;
use App\Contracts\WebsiteExtractorInterface;
use App\Services\Ai\ModelProvenance;
use App\Services\Ai\OllamaJsonClient;
use App\Services\Extractors\NullWebsiteExtractor;
use App\Services\Extractors\OllamaWebsiteExtractor;
use Tests\TestCase;

class ModelProvenanceTest extends TestCase
{
    public function test_china_origin_model_families_are_rejected(): void
    {
        $blocked = [
            'qwen3:14b',
            'qwen2.5:14b',
            'qwen2.5-coder:14b',
            'deepseek-v4.1-flash',
            'glm-5.3:cloud',
            'glm-5.3-flash',
            'kimi-k3',
            'kimi-k2.7-code',
            'minimax-m3',
            'mimo-v2.6-flash',
            'yi-large',
            'internlm3:8b',
            'ernie-4.5',
            'clef:27b',
            'bge-m3:latest',
        ];

        foreach ($blocked as $model) {
            $this->assertTrue(
                ModelProvenance::inspect($model)['china_origin'],
                "Expected {$model} to be flagged as China-origin"
            );
        }

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('originates from Alibaba (China)');
        ModelProvenance::assertAllowed('qwen3:14b');
    }

    public function test_non_china_origin_models_are_allowed(): void
    {
        $allowed = [
            'gpt-oss:20b',
            'gpt-oss:120b',
            'gemma4:26b',
            'gemma4:31b',
            'gemma2:latest',
            'llama3.1:latest',
            'mistral-large-4',
            'nemotron-3-super',
        ];

        foreach ($allowed as $model) {
            $this->assertFalse(
                ModelProvenance::inspect($model)['china_origin'],
                "Expected {$model} to be allowed"
            );
            ModelProvenance::assertAllowed($model);
        }
    }

    public function test_ollama_driver_refuses_to_construct_with_a_china_origin_model(): void
    {
        config()->set('ai_verification.driver', 'ollama');
        config()->set('ai_verification.ollama.model', 'qwen3:14b');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Refusing to use Ollama model "qwen3:14b"');

        app(AiJsonClient::class);
    }

    public function test_default_driver_is_ollama_with_a_non_china_default_model(): void
    {
        config()->set('ai_verification.driver', 'ollama');
        config()->set('ai_verification.ollama.model', 'gemma4:26b');

        $this->assertInstanceOf(OllamaWebsiteExtractor::class, app(WebsiteExtractorInterface::class));
        $this->assertFalse(ModelProvenance::inspect((string) config('ai_verification.ollama.model'))['china_origin']);
    }

    public function test_null_driver_resolves_to_null_extractor(): void
    {
        config()->set('ai_verification.driver', 'null');

        $this->assertInstanceOf(NullWebsiteExtractor::class, app(WebsiteExtractorInterface::class));
        $this->assertFalse(app(AiJsonClient::class)->configured());
    }

    public function test_ollama_cloud_is_the_default_endpoint_and_needs_an_api_key(): void
    {
        $this->assertSame('https://ollama.com', config('ai_verification.ollama.base_url'));
        $this->assertSame('gemma4:31b', config('ai_verification.ollama.model'));

        config()->set('ai_verification.driver', 'ollama');
        config()->set('ai_verification.ollama.api_key', null);
        $this->assertFalse(app(AiJsonClient::class)->configured());

        config()->set('ai_verification.ollama.api_key', 'test-ollama-key');
        $this->assertTrue(app(AiJsonClient::class)->configured());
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
