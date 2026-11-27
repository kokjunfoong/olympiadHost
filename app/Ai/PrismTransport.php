<?php

namespace App\Ai;

use App\Ai\Contracts\AiTransport;
use Prism\Prism\Enums\Provider;
use Prism\Prism\Facades\Prism;

final class PrismTransport implements AiTransport
{
    public function generate(string $provider, string $model, string $system, string $prompt, float $temperature, int $maxTokens): AiResult
    {
        $response = Prism::text()
            ->using(Provider::from($provider), $model)
            ->withSystemPrompt($system)
            ->withPrompt($prompt)
            ->usingTemperature($temperature)
            ->withMaxTokens($maxTokens)
            ->withClientOptions(['timeout' => config('ai.timeout')])
            ->withClientRetry(max(1, config('ai.retries') + 1), config('ai.retry_sleep_ms'))
            ->asText();

        return new AiResult(
            $response->text, $provider, $model,
            (int) $response->usage->promptTokens, (int) $response->usage->completionTokens,
        );
    }
}
