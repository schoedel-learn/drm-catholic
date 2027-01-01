<?php

namespace App\Services\Ai;

use App\Contracts\AiJsonClient;

class NullAiJsonClient implements AiJsonClient
{
    public function configured(): bool
    {
        return false;
    }

    public function json(string $prompt, array|string|null $format = 'json', ?int $timeout = null): mixed
    {
        return null;
    }
}
