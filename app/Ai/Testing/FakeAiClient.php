<?php

namespace App\Ai\Testing;

use App\Ai\AiAccess;
use App\Ai\AiResult;
use App\Ai\Contracts\AiClient;
use App\Ai\Exceptions\AiFailed;
use App\Ai\Exceptions\AiUnavailable;
use App\Ai\ModelChoice;
use App\Ai\UserKeys;

/**
 * Feature-level stand-in for controller tests: canned replies per feature,
 * every call recorded. A feature with no reply is unavailable.
 */
final class FakeAiClient implements AiClient
{
    /** @var list<array{feature:string,system:string,prompt:string,choice:?ModelChoice}> */
    public array $calls = [];

    /** @param array<string,string|\Throwable> $replies */
    public function __construct(public array $replies = []) {}

    public function available(string $feature): bool
    {
        // Same per-user gate as ManagedAiClient, so controller tests see generated accounts refused.
        return ! AiAccess::denied() && array_key_exists($feature, $this->replies);
    }

    public function usesOwnKey(string $feature, ?ModelChoice $choice = null): bool
    {
        return $choice !== null && app(UserKeys::class)->has(auth()->user(), $choice->provider);
    }

    public function text(string $feature, string $system, string $prompt, ?ModelChoice $choice = null): AiResult
    {
        return $this->reply($feature, compact('feature', 'system', 'prompt', 'choice') + ['images' => []]);
    }

    public function vision(string $feature, string $system, string $prompt, array $images, ?ModelChoice $choice = null): AiResult
    {
        return $this->reply($feature, compact('feature', 'system', 'prompt', 'choice', 'images'));
    }

    private function reply(string $feature, array $call): AiResult
    {
        if (! $this->available($feature)) {
            throw AiUnavailable::noProvider($feature);
        }

        $this->calls[] = $call;
        $reply = $this->replies[$feature];

        if ($reply instanceof \Throwable) {
            throw new AiFailed('fake failure', 0, $reply);
        }

        return new AiResult($reply, 'fake', 'fake-model', 1, 1);
    }
}
