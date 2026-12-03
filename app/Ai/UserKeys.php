<?php

namespace App\Ai;

use App\Models\User;
use App\Models\UserApiKey;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Encryption\StringEncrypter;

/**
 * Users' own provider keys ("bring your own key"). A call whose model belongs to a provider the
 * signed-in user has a key for runs on that key and skips the shared-key caps. Bound as a singleton:
 * keys are read once per request, so the limit check and the call see the same keys.
 */
final class UserKeys
{
    /** Never: their base URL is host config pointing at a local server, not a fixed public API. */
    private const NEVER = ['ollama'];

    /** @var array<int, array<string, string>> user id => provider => key */
    private array $loaded = [];

    /**
     * Providers a user may add a key for: those in config('ai.user_keys.providers') that the app knows,
     * minus any whose endpoint is not a fixed public API. Users never give a URL, only a key.
     *
     * @return array<string, string> provider => label
     */
    public static function providers(): array
    {
        $known = (array) config('ai.providers', []);
        $allowed = array_diff((array) config('ai.user_keys.providers', []), self::NEVER);

        return array_intersect_key($known, array_flip($allowed));
    }

    public static function enabled(): bool
    {
        return (bool) config('ai.user_keys.enabled', true) && self::providers() !== [];
    }

    /** The user's key for $provider, or null. Only ever the given user's own row. */
    public function key(?User $user, string $provider): ?string
    {
        if (! $user instanceof User || ! self::enabled() || ! array_key_exists($provider, self::providers())) {
            return null;
        }

        return $this->all($user)[$provider] ?? null;
    }

    public function has(?User $user, string $provider): bool
    {
        return $this->key($user, $provider) !== null;
    }

    /** @return array<string, string> */
    private function all(User $user): array
    {
        $id = (int) $user->getKey();

        return $this->loaded[$id] ??= UserApiKey::where('user_id', $id)->get()
            ->mapWithKeys(fn (UserApiKey $k) => [$k->provider => self::decrypted($k)])
            ->filter(fn (string $key) => $key !== '')
            ->all();
    }

    /** '' when the row cannot be decrypted (APP_KEY rotated): the call then runs as a server-key call and the user saves the key again. */
    private static function decrypted(UserApiKey $k): string
    {
        try {
            // The same decryption the model's encrypted cast does, on the raw column.
            return app(StringEncrypter::class)->decryptString((string) $k->getRawOriginal('api_key'));
        } catch (DecryptException) {
            return '';
        }
    }

    public function save(User $user, string $provider, string $key): void
    {
        $key = trim($key);
        UserApiKey::updateOrCreate(
            ['user_id' => $user->getKey(), 'provider' => $provider],
            ['api_key' => $key, 'last_four' => mb_substr($key, -4)],
        );
        $this->forget($user);
    }

    /** Whether a saved key was removed. */
    public function delete(User $user, string $provider): bool
    {
        $deleted = UserApiKey::where('user_id', $user->getKey())->where('provider', $provider)->delete();
        $this->forget($user);

        return $deleted > 0;
    }

    /** @return list<array{provider:string,label:string,last_four:string}> */
    public function listFor(User $user): array
    {
        $labels = self::providers();

        return UserApiKey::where('user_id', $user->getKey())->orderBy('provider')->get(['provider', 'last_four'])
            ->filter(fn (UserApiKey $k) => isset($labels[$k->provider]))
            ->map(fn (UserApiKey $k) => ['provider' => $k->provider, 'label' => $labels[$k->provider], 'last_four' => $k->last_four])
            ->values()->all();
    }

    public function forget(User $user): void
    {
        unset($this->loaded[(int) $user->getKey()]);
    }
}
