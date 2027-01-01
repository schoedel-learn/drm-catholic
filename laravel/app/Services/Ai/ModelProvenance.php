<?php

namespace App\Services\Ai;

use RuntimeException;

/**
 * Provenance guard for Ollama models.
 *
 * DRM Catholic serves Catholic dioceses, and diocesan staff are (rightly)
 * cautious about which jurisdictions can reach their data. The app therefore
 * refuses to run optional AI on model families whose upstream weights come
 * from China, even if an operator configures one by hand.
 *
 * Verify the upstream vendor before adding or removing an entry here; the
 * family name is the part of the model tag before ":", "/" or "@".
 */
class ModelProvenance
{
    /**
     * Model family prefixes whose upstream weights originate in China.
     *
     * @var array<string, string>
     */
    public const CHINA_ORIGIN_FAMILIES = [
        'qwen' => 'Alibaba (China)',
        'qwq' => 'Alibaba (China)',
        'deepseek' => 'DeepSeek (China)',
        'glm' => 'Zhipu AI (China)',
        'chatglm' => 'Zhipu AI (China)',
        'kimi' => 'Moonshot AI (China)',
        'moonshot' => 'Moonshot AI (China)',
        'minimax' => 'MiniMax (China)',
        'mimo' => 'Xiaomi (China)',
        'yi' => '01.AI (China)',
        'baichuan' => 'Baichuan (China)',
        'internlm' => 'Shanghai AI Lab (China)',
        'ernie' => 'Baidu (China)',
        'hunyuan' => 'Tencent (China)',
        'doubao' => 'ByteDance (China)',
        'step' => 'StepFun (China)',
        'bge' => 'BAAI (China)',
        // Cloudflare's Clef is fine-tuned from Qwen3.8-27B, so its base weights are China-derived.
        'clef' => 'Cloudflare, fine-tuned from Qwen (China-derived base weights)',
    ];

    /**
     * Model families verified to originate in the United States or Europe.
     * Informational only: families outside both lists are allowed.
     *
     * @var array<string, string>
     */
    public const NON_CHINA_FAMILIES = [
        'gpt-oss' => 'OpenAI (US), Apache-2.0',
        'gemma' => 'Google (US)',
        'gemma2' => 'Google (US)',
        'gemma3' => 'Google (US)',
        'gemma4' => 'Google (US)',
        'llama' => 'Meta (US)',
        'llama2' => 'Meta (US)',
        'llama3' => 'Meta (US)',
        'llama3.1' => 'Meta (US)',
        'llama3.2' => 'Meta (US)',
        'llama3.3' => 'Meta (US)',
        'llama4' => 'Meta (US)',
        'mistral' => 'Mistral AI (France)',
        'mistral-large' => 'Mistral AI (France)',
        'devstral' => 'Mistral AI (France)',
        'nemotron' => 'NVIDIA (US)',
        'phi' => 'Microsoft (US)',
        'granite' => 'IBM (US)',
        'command-r' => 'Cohere (Canada)',
    ];

    /**
     * @return array{family: string, china_origin: bool, vendor: ?string}
     */
    public static function inspect(string $model): array
    {
        $family = strtolower((string) preg_split('/[:\/@]/', trim($model))[0]);

        foreach (self::CHINA_ORIGIN_FAMILIES as $prefix => $vendor) {
            if ($family === $prefix || str_starts_with($family, $prefix)) {
                return ['family' => $family, 'china_origin' => true, 'vendor' => $vendor];
            }
        }

        return ['family' => $family, 'china_origin' => false, 'vendor' => self::NON_CHINA_FAMILIES[$family] ?? null];
    }

    /**
     * Throw when the model comes from a China-origin family.
     *
     * @throws RuntimeException
     */
    public static function assertAllowed(string $model): void
    {
        $inspection = self::inspect($model);

        if ($inspection['china_origin']) {
            throw new RuntimeException(
                "Refusing to use Ollama model \"{$model}\": it originates from {$inspection['vendor']}. "
                .'DRM Catholic only runs optional AI on non-China-origin models. Set OLLAMA_MODEL to a model such as '
                .'gemma4:31b (Google, US, actively maintained) or gpt-oss:120b (OpenAI, US, Apache-2.0).'
            );
        }
    }
}
