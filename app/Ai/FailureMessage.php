<?php

namespace App\Ai;

use App\Ai\Exceptions\AiException;
use App\Ai\Exceptions\AiFailed;
use App\Ai\Exceptions\AiUnavailable;
use App\Models\User;

/** User-facing text for a failed AI call. Never the provider's message or anything key-like. */
final class FailureMessage
{
    public static function for(AiException $e): string
    {
        if ($e instanceof AiUnavailable && $e->accessDenied) {
            return __('common.ai_disabled');
        }

        if ($e instanceof AiFailed && self::category($e) === 'user_key_rejected') {
            // Only the provider's name: never the key or the provider's own message.
            return __('ai.failure_user_key_rejected', ['provider' => (string) config('ai.providers.'.$e->provider, (string) $e->provider)]);
        }

        $key = match (self::category($e)) {
            'rate_limited' => 'ai.failure_busy',
            'timeout' => 'ai.failure_timeout',
            'auth' => 'ai.failure_not_set_up',
            // a 400 is also what providers send for a prompt over the context limit
            'bad_request' => 'ai.failure_bad_request',
            'unavailable' => self::host() ? 'ai.failure_unavailable_host' : 'ai.failure_unavailable',
            default => 'ai.failure_service',
        };

        return __($key);
    }

    public static function category(AiException $e): string
    {
        if ($e instanceof AiFailed) {
            return $e->category();
        }
        if ($e instanceof AiUnavailable && $e->noProvider) {
            return 'unavailable';
        }

        return 'error';
    }

    private static function host(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->isHost();
    }
}
