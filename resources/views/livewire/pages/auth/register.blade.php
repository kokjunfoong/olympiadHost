<?php

use App\Models\User;
use App\Providers\RouteServiceProvider;
use App\Support\Username;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.guest')] class extends Component
{
    public string $name = '';
    public string $username = '';
    public string $email = '';
    public string $password = '';
    public string $password_confirmation = '';

    // Accounts are handed out by the host; self sign-up exists only while olym.registration_open is on.
    // Checked on the page and on the action, since a Livewire call does not pass the route again.
    public function mount(): void
    {
        abort_unless(config('olym.registration_open'), 404);
    }

    /**
     * Handle an incoming registration request.
     */
    public function register(): void
    {
        abort_unless(config('olym.registration_open'), 404);

        $this->username = Username::normalize($this->username);

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => Username::rules(),
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'password' => ['required', 'string', 'confirmed', Rules\Password::defaults()],
        ]);

        $validated['password'] = Hash::make($validated['password']);
        // Blank: the User model derives one from the email.
        $validated['username'] = $validated['username'] ?: null;

        event(new Registered($user = User::create($validated)));

        Auth::login($user);

        $this->redirect(RouteServiceProvider::home(), navigate: true);
    }
}; ?>

<div>
    <form method="POST" wire:submit="register">
        @csrf
        <!-- Name -->
        <div>
            <x-input-label for="name" :value="__('auth.name')" />
            <x-text-input wire:model="name" id="name" class="block mt-1 w-full" type="text" name="name" required autofocus autocomplete="name" />
            <x-input-error :messages="$errors->get('name')" class="mt-2" />
        </div>

        <!-- Email Address -->
        <div class="mt-4">
            <x-input-label for="email" :value="__('auth.email')" />
            <x-text-input wire:model="email" id="email" class="block mt-1 w-full" type="email" name="email" required autocomplete="username" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <!-- Username (optional) -->
        <div class="mt-4">
            <x-input-label for="username" :value="__('auth.username_optional')" />
            <x-text-input wire:model="username" id="username" class="block mt-1 w-full" type="text" name="username" maxlength="50" autocapitalize="none" spellcheck="false" autocomplete="off" />
            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ __('auth.blank_the_part_of_your') }}</p>
            <x-input-error :messages="$errors->get('username')" class="mt-2" />
        </div>

        <!-- Password -->
        <div class="mt-4">
            <x-input-label for="password" :value="__('auth.password')" />

            <x-text-input wire:model="password" id="password" class="block mt-1 w-full"
                            type="password"
                            name="password"
                            required autocomplete="new-password" />

            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <!-- Confirm Password -->
        <div class="mt-4">
            <x-input-label for="password_confirmation" :value="__('auth.confirm_password')" />

            <x-text-input wire:model="password_confirmation" id="password_confirmation" class="block mt-1 w-full"
                            type="password"
                            name="password_confirmation" required autocomplete="new-password" />

            <x-input-error :messages="$errors->get('password_confirmation')" class="mt-2" />
        </div>



        <div class="flex items-center justify-end mt-4">
            <a class="underline text-sm text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-gray-100 rounded-md focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 dark:focus:ring-offset-gray-800" href="{{ route('login') }}" wire:navigate>
                {{ __('auth.already_registered') }}
            </a>

            <x-primary-button class="ms-4">
                {{ __('auth.register') }}
            </x-primary-button>
        </div>
    </form>
</div>
