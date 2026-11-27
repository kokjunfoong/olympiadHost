<?php

namespace App\Ai;

final class ProviderKeys
{
    /** Keys come from .env through config/prism.php; this only reports whether one is set. */
    public static function isSet(string $provider): bool
    {
        if (! array_key_exists($provider, config('ai.providers'))) {
            return false;
        }

        $key = $provider === 'ollama' ? 'url' : 'api_key';

        return trim((string) config("prism.providers.$provider.$key")) !== '';
    }
}
