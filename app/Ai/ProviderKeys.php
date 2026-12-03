<?php

namespace App\Ai;

use App\Ai\Testing\DemoAi;

final class ProviderKeys
{
    /** Keys come from .env through config/prism.php; this only reports whether one is set. */
    public static function isSet(string $provider): bool
    {
        if (! array_key_exists($provider, config('ai.providers'))) {
            return false;
        }

        // The offline demo mode has no keys but must count every provider as set up.
        if (DemoAi::active()) {
            return true;
        }

        $key = $provider === 'ollama' ? 'url' : 'api_key';

        return trim((string) config("prism.providers.$provider.$key")) !== '';
    }

    /** A call to $provider can run for the signed-in user: the server has a key, or the user brought their own. */
    public static function usable(string $provider): bool
    {
        return self::isSet($provider) || app(UserKeys::class)->has(auth()->user(), $provider);
    }
}
