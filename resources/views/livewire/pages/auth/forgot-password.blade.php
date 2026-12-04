<?php

use App\Models\User;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.guest')] class extends Component
{
    /** An email address or a username; as on the login form, "@" means email. */
    public string $email = '';

    /**
     * Send a password reset link for the account named by email or username. The answer is the
     * same whether or not the account exists or has a reachable address: no account enumeration.
     */
    public function sendPasswordResetLink(): void
    {
        $this->validate([
            'email' => ['required', 'string', 'max:255'],
        ], [], ['email' => __('email or username')]);

        $key = 'forgot-password:'.sha1((string) request()->ip());
        if (RateLimiter::tooManyAttempts($key, 5)) {
            $this->addError('email', __('Too many attempts. Please wait a minute and try again.'));

            return;
        }
        RateLimiter::hit($key, 60);

        $login = Str::lower(trim($this->email));
        $column = str_contains($login, '@') ? 'email' : 'username';
        $user = User::whereRaw("lower($column) = ?", [$login])
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->first();

        // No reachable address (a generated account without a recovery email): send nothing, say the same.
        // The broker's own throttle (one link per account per minute) still applies; its answer is ignored.
        // A guest can name any address as a generated team's recovery email, so each destination mailbox
        // gets at most 3 reset mails a day, whichever accounts point at it; past that it is silently skipped.
        $to = $user?->passwordResetAddress();
        if ($to !== null) {
            $mailbox = 'forgot-password-to:'.sha1(Str::lower(trim($to)));
            if (! RateLimiter::tooManyAttempts($mailbox, 3)) {
                RateLimiter::hit($mailbox, 86400);
                Password::sendResetLink(['email' => $user->email]);
            }
        }

        $this->reset('email');

        session()->flash('status', __('If that account exists and has a reachable email, a reset link has been sent.'));
    }
}; ?>

<div>
    <div class="mb-4 text-sm text-gray-600 dark:text-gray-400">
        {{ __('auth.forgot_your_password_enter_your') }}
    </div>

    <!-- Session Status -->
    <x-auth-session-status class="mb-4" :status="session('status')" />

    <form method="POST" wire:submit="sendPasswordResetLink">
        @csrf
        <!-- Email or username -->
        <div>
            <x-input-label for="email" :value="__('auth.email_or_username')" />
            <x-text-input wire:model="email" id="email" class="block mt-1 w-full" type="text" name="email" required autofocus autocomplete="username" autocapitalize="none" spellcheck="false" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <div class="flex items-center justify-end mt-4">
            <x-primary-button>
                {{ __('auth.email_password_reset_link') }}
            </x-primary-button>
        </div>
    </form>
</div>
