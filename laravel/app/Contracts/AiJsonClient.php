<?php

namespace App\Contracts;

interface AiJsonClient
{
    /**
     * Whether the server is configured to call an AI provider (driver not null,
     * endpoint reachable in principle, and a permitted model selected).
     */
    public function configured(): bool;

    /**
     * Ask the configured provider for a JSON response to the prompt.
     *
     * @param  array<string, mixed>|string|null  $format  JSON schema, "json", or null for free-form output
     * @return mixed Decoded JSON, or null when the provider returned no parseable JSON
     *
     * @throws \RuntimeException when the provider request fails or the model is not permitted
     */
    public function json(string $prompt, array|string|null $format = 'json', ?int $timeout = null): mixed;
}
