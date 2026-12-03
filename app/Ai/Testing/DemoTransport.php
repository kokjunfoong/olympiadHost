<?php

namespace App\Ai\Testing;

use App\Ai\AiResult;
use App\Ai\Contracts\AiTransport;

/**
 * Offline stand-in for a provider, for recording demos without keys. It recognises the feature from the
 * fixed system prompt and answers with a realistic canned reply built from the actual input.
 */
final class DemoTransport implements AiTransport
{
    public function generate(string $provider, string $model, string $system, string $prompt, float $temperature, int $maxTokens, ?string $apiKey = null): AiResult
    {
        return $this->answer($provider, $model, $system, $prompt);
    }

    public function generateWithImages(string $provider, string $model, string $system, string $prompt, array $images, float $temperature, int $maxTokens, ?string $apiKey = null): AiResult
    {
        return $this->answer($provider, $model, $system, $prompt);
    }

    private function answer(string $provider, string $model, string $system, string $prompt): AiResult
    {
        $this->wait();

        $text = match (true) {
            str_contains($system, 'translation bot, translating') => DemoReplies::translation($system, $prompt, $model),
            str_contains($system, 'translation comparison bot') => DemoReplies::critique($prompt),
            str_contains($system, 'comment categorization assistant') => DemoReplies::commentGroups($prompt),
            str_contains($system, 'help assistant of this olympiad') => DemoReplies::help($prompt),
            str_contains($system, 'scanned, handwritten answer sheets') => DemoReplies::reading($prompt),
            default => 'Sample reply from the offline demo model.',
        };

        return new AiResult($text, $provider, $model, (int) ceil(strlen($system.$prompt) / 4), (int) ceil(strlen($text) / 4));
    }

    private function wait(): void
    {
        $ms = config('ai.fake_delay_ms');
        $ms = $ms === null ? (app()->environment('testing') ? 0 : 800) : (int) $ms;
        if ($ms > 0) {
            usleep($ms * 1000);
        }
    }
}
