<?php

namespace App\Ai\Contracts;

use App\Ai\AiImage;
use App\Ai\AiResult;

/** One raw call to one provider and model; fallback and logging live above it. */
interface AiTransport
{
    public function generate(string $provider, string $model, string $system, string $prompt, float $temperature, int $maxTokens, ?string $apiKey = null): AiResult;

    /** @param list<AiImage> $images */
    public function generateWithImages(string $provider, string $model, string $system, string $prompt, array $images, float $temperature, int $maxTokens, ?string $apiKey = null): AiResult;
}
