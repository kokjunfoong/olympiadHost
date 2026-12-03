<?php

namespace App\Ai;

use App\Models\AiFeatureSetting;
use InvalidArgumentException;

final class AiSettings
{
    /** @return list<string> */
    public function features(): array
    {
        return array_keys(config('ai.features'));
    }

    /** A saved override wins; otherwise the config/env defaults. */
    public function for(string $feature): FeatureSettings
    {
        $defaults = config("ai.features.$feature");
        if ($defaults === null) {
            throw new InvalidArgumentException("Unknown AI feature [$feature].");
        }

        $override = AiFeatureSetting::where('feature', $feature)->first();
        $row = $override ? $override->only(['provider', 'model', 'temperature', 'max_tokens', 'fallback_provider', 'fallback_model']) : $defaults;

        return new FeatureSettings(
            $feature,
            (string) $row['provider'],
            (string) $row['model'],
            (float) $row['temperature'],
            (int) $row['max_tokens'],
            (string) ($row['fallback_provider'] ?? 'none'),
            (string) ($row['fallback_model'] ?? ''),
            $override !== null,
        );
    }

    /** Features that send images may only use models the catalog marks as vision-capable. */
    public function needsVision(string $feature): bool
    {
        return (bool) config("ai.features.$feature.vision", false);
    }

    /** The attempts whose provider is known and has its key (or URL) set. */
    public function usableAttempts(string $feature): array
    {
        return array_values(array_filter(
            $this->for($feature)->attempts(),
            fn ($a) => ProviderKeys::usable($a['provider']) && $a['model'] !== '',
        ));
    }
}
