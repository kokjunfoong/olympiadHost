<?php

namespace App\Livewire;

use App\Ai\UserKeys;
use App\Models\User;
use App\Support\Audit;
use App\Support\GuestSession;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

/**
 * Profile list of the user's own provider keys. A key is write-only: after saving, only the provider and
 * its last four characters are shown, and the typed key is cleared from the component on every outcome
 * so it never travels back to the browser in a Livewire snapshot.
 */
class AiKeys extends Component
{
    public string $provider = '';

    public string $apiKey = '';

    public ?string $status = null;

    public function save(UserKeys $keys): void
    {
        $user = self::user();
        $this->status = null;
        try {
            $this->validate([
                'provider' => ['required', 'string', Rule::in(array_keys(UserKeys::providers()))],
                'apiKey' => ['required', 'string', 'min:16', 'max:500', 'regex:/^[A-Za-z0-9._\-]+$/'],
            ], ['provider.in' => __('ai.own_key_bad_provider'), 'provider.required' => __('ai.own_key_bad_provider'), 'apiKey.regex' => __('ai.own_key_bad_format')]);
        } catch (ValidationException $e) {
            $this->reset('apiKey');

            throw $e;
        }

        $keys->save($user, $this->provider, $this->apiKey);
        Audit::record('ai_key.save', 'user', $user->id, null, null, ['provider' => $this->provider]);
        $this->reset('apiKey', 'provider');
        $this->status = __('ai.own_key_saved');
    }

    public function delete(string $provider, UserKeys $keys): void
    {
        // A key typed but not saved must not ride along in the snapshot of this other action.
        $this->reset('apiKey');
        $user = self::user();
        if (! $keys->delete($user, $provider)) {
            return;
        }
        Audit::record('ai_key.delete', 'user', $user->id, null, ['provider' => $provider]);
        $this->status = __('ai.own_key_deleted');
    }

    /** Same visibility as the panel: a signed-in, AI-enabled, non-guest user while user keys are on. */
    public static function visibleTo(mixed $user): bool
    {
        return $user instanceof User && ! $user->ai_disabled && ! GuestSession::active() && UserKeys::enabled();
    }

    private static function user(): User
    {
        $user = auth()->user();
        abort_unless(self::visibleTo($user), 403);

        return $user;
    }

    public function render(UserKeys $keys)
    {
        $user = auth()->user();

        return view('livewire.ai-keys', [
            'rows' => $user instanceof User ? $keys->listFor($user) : [],
            'providers' => UserKeys::providers(),
        ]);
    }
}
