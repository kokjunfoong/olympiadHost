<?php

namespace App\Ai;

use App\Ai\Contracts\AiTransport;
use Prism\Prism\Enums\Provider;
use Prism\Prism\Facades\Prism;
use Prism\Prism\Text\PendingRequest;
use Prism\Prism\ValueObjects\Media\Image;
use Prism\Prism\ValueObjects\Messages\UserMessage;

final class PrismTransport implements AiTransport
{
    public function generate(string $provider, string $model, string $system, string $prompt, float $temperature, int $maxTokens, ?string $apiKey = null): AiResult
    {
        return $this->send($this->request($provider, $model, $system, $temperature, $maxTokens, $apiKey)->withPrompt($prompt), $provider, $model);
    }

    public function generateWithImages(string $provider, string $model, string $system, string $prompt, array $images, float $temperature, int $maxTokens, ?string $apiKey = null): AiResult
    {
        $media = array_map(fn (AiImage $i) => Image::fromBase64($i->base64, $i->mime), $images);

        return $this->send(
            $this->request($provider, $model, $system, $temperature, $maxTokens, $apiKey)->withMessages([new UserMessage($prompt, $media)]),
            $provider, $model,
        );
    }

    private function request(string $provider, string $model, string $system, float $temperature, int $maxTokens, ?string $apiKey): PendingRequest
    {
        $request = Prism::text()->using(Provider::from($provider), $model);
        if ($apiKey !== null) {
            // Only the key is the user's: the URL stays the host's config, and the host's OpenAI
            // organisation/project must not be attached to someone else's key.
            $request->usingProviderConfig(array_merge(
                (array) config("prism.providers.$provider", []),
                ['api_key' => $apiKey, 'organization' => null, 'project' => null],
            ));
        }

        return $request
            ->withSystemPrompt($system)
            ->usingTemperature($temperature)
            ->withMaxTokens($maxTokens)
            ->withClientOptions(['timeout' => config('ai.timeout')])
            ->withClientRetry(max(1, config('ai.retries') + 1), config('ai.retry_sleep_ms'));
    }

    private function send(PendingRequest $request, string $provider, string $model): AiResult
    {
        $response = $request->asText();

        return new AiResult(
            $response->text, $provider, $model,
            (int) $response->usage->promptTokens, (int) $response->usage->completionTokens,
        );
    }
}
