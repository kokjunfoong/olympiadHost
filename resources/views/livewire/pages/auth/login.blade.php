<?php

use App\Livewire\Forms\LoginForm;
use App\Providers\RouteServiceProvider;
use App\Support\ProvisionException;
use App\Support\RecoveryEmail;
use App\Support\TestAccountProvisioner;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Session;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.guest')] class extends Component
{
    public LoginForm $form;

    /**
     * Handle an incoming authentication request.
     */
    public function login(): void
    {
        $this->validate();

        $this->form->authenticate();

        Session::regenerate();

        $this->redirectIntended(default: RouteServiceProvider::home(), navigate: true);
    }

    public string $teamCountry = '';

    // Optional; password reset links for the generated accounts go there.
    public string $teamRecoveryEmail = '';

    // Honeypot: hidden from people, filled in by naive bots.
    public string $website = '';

    public ?string $teamNotice = null;

    // Protected, so the passwords are rendered in this one response and never
    // round-trip in the Livewire snapshot: they are shown exactly once.
    protected ?array $generated = null;

    public function generateTeam(TestAccountProvisioner $provisioner): void
    {
        abort_unless(config('olym.team_generator.enabled'), 404);
        $this->teamNotice = null;

        $ip = (string) request()->ip();
        $key = 'team-generator:'.sha1($ip);
        if (RateLimiter::tooManyAttempts($key, 5)) {
            $this->teamNotice = __('Too many attempts. Please wait a minute and try again.');

            return;
        }
        RateLimiter::hit($key, 60);

        if ($this->website !== '') {
            $this->teamNotice = __('Could not generate a team. Please try again later.');

            return;
        }

        $this->teamRecoveryEmail = (string) RecoveryEmail::normalize($this->teamRecoveryEmail);
        $this->validate([
            'teamCountry' => ['required', 'string', 'in:'.implode(',', (array) config('olym.provision.countries'))],
            'teamRecoveryEmail' => RecoveryEmail::rules(),
        ], [], ['teamCountry' => __('country'), 'teamRecoveryEmail' => __('recovery email')]);

        try {
            $this->generated = $provisioner->generateTeam($this->teamCountry, $ip, $this->teamRecoveryEmail) + ['country' => $this->teamCountry];
        } catch (ProvisionException $e) {
            $this->teamNotice = in_array($e->getCode(), [TestAccountProvisioner::EXIT_IP_LIMIT, TestAccountProvisioner::EXIT_DAILY_CAP], true)
                ? $e->getMessage()
                : __('Could not generate a team. Please try again later.');
        }
    }

    public function with(): array
    {
        return ['generated' => $this->generated];
    }
}; ?>

<div>
    <!-- Session Status -->
    <x-auth-session-status class="mb-4" :status="session('status')" />

    <form wire:submit="login">
        <!-- Email or username -->
        <div>
            <x-input-label for="login" :value="__('Email or username')" />
            <x-text-input wire:model="form.login" id="login" class="block mt-1 w-full" type="text" name="login" required autofocus autocomplete="username" autocapitalize="none" spellcheck="false" />
            <x-input-error :messages="$errors->get('form.login')" class="mt-2" />
        </div>

        <!-- Password -->
        <div class="mt-4">
            <x-input-label for="password" :value="__('Password')" />

            <x-text-input wire:model="form.password" id="password" class="block mt-1 w-full"
                            type="password"
                            name="password"
                            required autocomplete="current-password" />

            <x-input-error :messages="$errors->get('form.password')" class="mt-2" />
        </div>

        <!-- Remember Me -->
        <div class="block mt-4">
            <label for="remember" class="inline-flex items-center">
                <input wire:model="form.remember" id="remember" type="checkbox" class="rounded dark:bg-gray-900 border-gray-300 dark:border-gray-700 text-indigo-600 shadow-sm focus:ring-indigo-500 dark:focus:ring-indigo-600 dark:focus:ring-offset-gray-800" name="remember">
                <span class="ms-2 text-sm text-gray-600 dark:text-gray-400">{{ __('Remember me') }}</span>
            </label>
        </div>

        <div class="flex items-center justify-end mt-4">
            @if (Route::has('password.request'))
                <a class="underline text-sm text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-gray-100 rounded-md focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 dark:focus:ring-offset-gray-800" href="{{ route('password.request') }}" wire:navigate>
                    {{ __('Forgot your password?') }}
                </a>
            @endif

            <x-primary-button class="ms-3">
                {{ __('Log in') }}
            </x-primary-button>
        </div>
    </form>

    @if (config('olym.team_generator.enabled'))
        <div id="team-generator" class="mt-6 p-4 text-sm text-gray-700 dark:text-gray-300 bg-gray-50 dark:bg-gray-900 rounded-md">
            <h2 class="text-base font-semibold leading-snug mb-0">{{ __('Generate team accounts') }}<x-help key="login.team_generator" /></h2>
            @if ($generated)
                <div id="team-credentials" role="status" class="mt-2">
                    <p class="font-semibold text-red-700 dark:text-red-400">{{ __('Copy these now: they will not be shown again.') }}</p>
                    <dl class="mt-2 mb-0 grid grid-cols-[auto,1fr] gap-x-3 gap-y-1">
                        <dt>{{ __('Country') }}</dt><dd class="m-0 min-w-0 break-all"><code>{{ $generated['country'] }}</code></dd>
                        <dt>{{ __('Delegation') }}</dt><dd class="m-0 min-w-0 break-all"><code>{{ $generated['delegation'] }}</code></dd>
                        <dt>{{ __('Log in at') }}</dt><dd class="m-0 min-w-0 break-all"><a class="underline" href="{{ $generated['login_url'] }}">{{ $generated['login_url'] }}</a></dd>
                        @if ($generated['recovery_email'] ?? null)
                            <dt>{{ __('Recovery email') }}</dt><dd class="m-0 min-w-0 break-all"><code>{{ $generated['recovery_email'] }}</code></dd>
                        @endif
                    </dl>
                    @php
                        $recoveryHint = ($generated['recovery_email'] ?? null)
                            ? __('Forgot password? Use the link on the login page; the reset link goes to the recovery email.')
                            : __('No recovery email: if you lose these, ask the host.');
                        // The one plain-text block behind both "Copy all" and "Download .txt"; built here,
                        // never stored or served again, so the passwords stay shown-once.
                        $copyAll = config('app.name')."\n".__('Log in at').': '.$generated['login_url']."\n".__('Country').': '.$generated['country']."\n".__('Delegation').': '.$generated['delegation']
                            .(($generated['recovery_email'] ?? null) ? "\n".__('Recovery email').': '.$generated['recovery_email'] : '')
                            ."\n".__('Generated').': '.now()->format('Y-m-d H:i T');
                        foreach ($generated['accounts'] as $account) {
                            $copyAll .= "\n\n".__('Role').': '.implode(', ', $account['roles'])."\n".__('Username').': '.$account['username']."\n".__('Email').': '.$account['email']."\n".__('Password').': '.$account['password'];
                        }
                        $copyAll .= "\n\n".__('AI features are off for these accounts.')."\n".$recoveryHint."\n";
                    @endphp
                    <ul class="mt-3 space-y-2 ps-0 mb-0 list-none">
                        @foreach ($generated['accounts'] as $account)
                            <li class="rounded-md bg-white dark:bg-gray-800 p-3 shadow-sm">
                                <p class="mb-0 font-semibold capitalize">{{ implode(', ', $account['roles']) }}</p>
                                <dl class="mt-1 mb-0 space-y-2">
                                    @foreach ([__('Username') => $account['username'], __('Email') => $account['email'], __('Password') => $account['password']] as $label => $value)
                                        <div>
                                            <dt class="text-xs text-gray-500 dark:text-gray-400">{{ $label }}</dt>
                                            <dd class="m-0 flex items-center gap-2">
                                                <code class="min-w-0 flex-1 select-all break-all">{{ $value }}</code>
                                                <button type="button" data-copy="{{ $value }}" data-copied="{{ __('Copied') }}" aria-label="{{ __('Copy') }}: {{ $label }}" class="shrink-0 rounded border border-gray-300 dark:border-gray-600 px-2 py-0.5 text-xs font-medium text-gray-700 dark:text-gray-200 hover:bg-gray-100 dark:hover:bg-gray-700">{{ __('Copy') }}</button>
                                            </dd>
                                        </div>
                                    @endforeach
                                </dl>
                            </li>
                        @endforeach
                    </ul>
                    <pre id="team-credentials-text" hidden>{{ $copyAll }}</pre>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <button type="button" id="copy-all-credentials" data-copy="{{ $copyAll }}" data-copied="{{ __('Copied') }}" class="inline-flex items-center rounded-md border border-gray-300 dark:border-gray-600 px-3 py-1.5 text-xs font-semibold text-gray-700 dark:text-gray-200 hover:bg-gray-100 dark:hover:bg-gray-700">{{ __('Copy all') }}</button>
                        <button type="button" id="download-credentials" data-download-text="team-credentials-text" data-filename="olymproject-{{ $generated['delegation'] }}-accounts.txt" class="inline-flex items-center rounded-md border border-gray-300 dark:border-gray-600 px-3 py-1.5 text-xs font-semibold text-gray-700 dark:text-gray-200 hover:bg-gray-100 dark:hover:bg-gray-700">{{ __('Download .txt') }}</button>
                    </div>
                    <p class="mt-2">{{ __('AI features are turned off for these accounts.') }}</p>
                    <p id="team-recovery-hint" class="mt-1 mb-0">{{ $recoveryHint }}</p>
                </div>
            @else
                <p class="mt-1">{{ __('Creates a new test delegation with a leader, a grader, a translator and a reviewer account. AI features are off for them.') }}</p>
                <form wire:submit="generateTeam" class="mt-2">
                    <div>
                        <x-input-label for="team-country">{{ __('Country') }} <x-help key="login.team_country" /></x-input-label>
                        <select wire:model="teamCountry" id="team-country" name="team_country" required class="block mt-1 w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 rounded-md shadow-sm">
                            <option value="">{{ __('Choose a country') }}</option>
                            @foreach ((array) config('olym.provision.countries') as $code)
                                <option value="{{ $code }}">{{ $code }}</option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('teamCountry')" class="mt-2" />
                    </div>
                    <div class="mt-3">
                        <x-input-label for="team-recovery-email">{{ __('Recovery email (optional)') }} <x-help key="login.team_recovery_email" /></x-input-label>
                        <x-text-input wire:model="teamRecoveryEmail" id="team-recovery-email" class="block mt-1 w-full" type="email" name="team_recovery_email" maxlength="254" autocomplete="email" autocapitalize="none" spellcheck="false" />
                        <x-input-error :messages="$errors->get('teamRecoveryEmail')" class="mt-2" />
                    </div>
                    <div class="hidden" aria-hidden="true">
                        <label for="team-website">Website</label>
                        <input wire:model="website" id="team-website" name="website" type="text" tabindex="-1" autocomplete="off">
                    </div>
                    <x-primary-button class="mt-3" id="generate-team">{{ __('Generate team accounts') }}</x-primary-button>
                </form>
            @endif
            @if ($teamNotice)
                <p id="team-notice" class="mt-2 text-red-700 dark:text-red-400">{{ $teamNotice }}</p>
            @endif
        </div>
    @endif

    @if (filled(config('olym.request_email')))
        <div id="request-test-account" class="mt-6 p-4 text-sm text-gray-700 dark:text-gray-300 bg-gray-50 dark:bg-gray-900 rounded-md">
            <h2 class="text-base font-semibold leading-snug mb-0">{{ __('Request Test Account') }} <x-help key="login.request_test_account" /></h2>
            <p class="mt-1">
                {{ __('Email :email with the country (for example USA) and the permissions you want from the list below. You get a temporary account for a new test delegation, valid for :days days.', ['email' => config('olym.request_email'), 'days' => config('olym.provision.ttl_days')]) }}
            </p>
            <p class="mt-2 font-medium">{{ __('Bundles') }}</p>
            <ul class="list-disc ms-5">
                @foreach (\App\Support\TestAccountPolicy::describedBundles() as $name => $description)
                    <li><code>{{ $name }}</code> - {{ $description }}</li>
                @endforeach
            </ul>
            <p class="mt-2 font-medium">{{ __('Single permissions') }}</p>
            <ul class="list-disc ms-5">
                @foreach (\App\Support\TestAccountPolicy::describedPermissions() as $name => $description)
                    <li><code>{{ $name }}</code> - {{ $description }}</li>
                @endforeach
            </ul>
            @if (filled(config('olym.demo_readonly_email')))
                <p class="mt-2">{{ __('Just looking around? A read-only demo account exists: :email', ['email' => config('olym.demo_readonly_email')]) }}</p>
            @endif
        </div>
    @endif
</div>
