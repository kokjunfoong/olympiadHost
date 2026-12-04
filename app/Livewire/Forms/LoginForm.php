<?php

namespace App\Livewire\Forms;

use App\Models\User;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Validate;
use Livewire\Form;

class LoginForm extends Form
{
    /** An email address or a username; usernames never contain "@", so "@" means email. */
    #[Validate('required|string|max:255')]
    public string $login = '';

    #[Validate('required|string')]
    public string $password = '';

    #[Validate('boolean')]
    public bool $remember = false;

    /** Failed attempts from one address, over all logins, per minute. */
    public const PER_IP_ATTEMPTS = 20;

    /** Failed attempts on one account (or one unknown login), per minute. */
    public const PER_ACCOUNT_ATTEMPTS = 5;

    /**
     * Attempt to authenticate the request's credentials.
     *
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        if (! Auth::attempt($this->credentials(), $this->remember)) {
            RateLimiter::hit($this->throttleKey());
            RateLimiter::hit($this->ipThrottleKey());

            // One message for an unknown login and a wrong password: no account enumeration.
            throw ValidationException::withMessages([
                'form.login' => trans('auth.failed'),
            ]);
        }

        RateLimiter::clear($this->throttleKey());
    }

    /** @return array{0: string, 1: string} the lookup column and the normalised login */
    protected function loginLookup(): array
    {
        $login = Str::lower(trim($this->login));

        return [str_contains($login, '@') ? 'email' : 'username', $login];
    }

    /** @return array<int|string, mixed> */
    protected function credentials(): array
    {
        [$column, $login] = $this->loginLookup();

        return [
            'password' => $this->password,
            fn ($q) => $q->whereRaw("lower($column) = ?", [$login]),
            fn ($q) => $q->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now())),
        ];
    }

    /**
     * Ensure the authentication request is not rate limited.
     */
    protected function ensureIsNotRateLimited(): void
    {
        $key = match (true) {
            RateLimiter::tooManyAttempts($this->ipThrottleKey(), self::PER_IP_ATTEMPTS) => $this->ipThrottleKey(),
            RateLimiter::tooManyAttempts($this->throttleKey(), self::PER_ACCOUNT_ATTEMPTS) => $this->throttleKey(),
            default => null,
        };
        if ($key === null) {
            return;
        }

        event(new Lockout(request()));

        $seconds = RateLimiter::availableIn($key);

        throw ValidationException::withMessages([
            'form.login' => trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    /**
     * The per-account key: the user id when the login names an account, so its username and its email share
     * one counter; otherwise the normalised login. Still per address, so a stranger cannot lock the owner out.
     */
    protected function throttleKey(): string
    {
        [$column, $login] = $this->loginLookup();
        $id = User::whereRaw("lower($column) = ?", [$login])->value('id');

        return ($id !== null ? 'login:user:'.$id : 'login:name:'.Str::transliterate($login)).'|'.request()->ip();
    }

    protected function ipThrottleKey(): string
    {
        return 'login:ip:'.request()->ip();
    }
}
