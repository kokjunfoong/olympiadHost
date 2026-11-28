<?php

namespace App\Providers;

use App\Ai\Contracts\AiClient;
use App\Ai\Contracts\AiTransport;
use App\Ai\ManagedAiClient;
use App\Ai\PrismTransport;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Decided on each resolve, so the local-only guard is read from the live config.
        $this->app->bind(AiTransport::class, fn () => \App\Ai\Testing\DemoAi::active() ? new \App\Ai\Testing\DemoTransport : $this->app->make(PrismTransport::class));
        $this->app->bind(AiClient::class, ManagedAiClient::class);
        $this->app->singleton(\App\Ai\ModelAllowlist::class);

        if (self::shouldForceHttps(config('app.force_https'), (string) config('app.url'))) {
            URL::forceScheme(scheme: 'https');
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Schema::defaultStringLength(191);

        // The reset mail may land at a team's recovery email, so it names the site and the account.
        ResetPassword::toMailUsing(fn ($notifiable, string $token) => self::resetPasswordMail($notifiable, $token));

        // Read-only users may run no Livewire action except these; deny by
        // default so a new write action cannot slip past (ReadOnlyGuard
        // lets the shared livewire/update endpoint through for this check).
        \Livewire\on('call', function ($component, string $method, array $params = []) {
            $user = auth()->user();
            // A dispatched event runs its listener without a second 'call' hook,
            // so judge the listener method the event resolves to.
            if ($method === '__dispatch' && $user && $user->isReadOnly()) {
                try {
                    $method = \Livewire\Features\SupportEvents\SupportEvents::getListenerMethodName($component, $params[0] ?? '');
                } catch (\Throwable) {
                    return;
                }
            }
            if ($user && $user->isReadOnly()
                && ! in_array($method, self::READ_ONLY_LIVEWIRE_ACTIONS, true)
                && ! in_array($method, self::READ_ONLY_COMPONENT_ACTIONS[$component::class] ?? [], true)) {
                abort(403, 'This account is read-only.');
            }
        });
    }

    public static function resetPasswordMail(mixed $notifiable, string $token): MailMessage
    {
        $url = url(route('password.reset', ['token' => $token, 'email' => $notifiable->getEmailForPasswordReset()], false));
        $site = (string) config('app.name');
        $minutes = config('auth.passwords.'.config('auth.defaults.passwords').'.expire');

        return (new MailMessage)
            ->subject(__(':site: reset the password of :username', ['site' => $site, 'username' => $notifiable->username]))
            ->line(__('Someone asked to reset the password of the :site account ":username".', ['site' => $site, 'username' => $notifiable->username]))
            ->action(__('Reset Password'), $url)
            ->line(__('This password reset link will expire in :count minutes.', ['count' => $minutes]))
            ->line(__('If you did not request this, ignore this email: the password stays as it is.'));
    }

    /** FORCE_HTTPS wins when set; otherwise follow APP_URL, so the http Docker quickstart keeps working. */
    public static function shouldForceHttps(mixed $flag, string $appUrl): bool
    {
        if ($flag !== null && $flag !== '') {
            return filter_var($flag, FILTER_VALIDATE_BOOL);
        }

        return str_starts_with(strtolower($appUrl), 'https://');
    }

    public const READ_ONLY_LIVEWIRE_ACTIONS = ['logout', '$refresh', '$set'];

    /**
     * Actions allowed to read-only users on one component only, so a same-named
     * write action elsewhere stays refused. The help chat only answers questions:
     * it writes nothing but its session history and an ai_usage_logs row. The tour
     * writes only the user's own tour_version/tour_completed_at, so a read-only user can finish it.
     */
    public const READ_ONLY_COMPONENT_ACTIONS = [
        \App\Livewire\HelpChat::class => ['ask', 'clear'],
        \App\Livewire\Tour::class => ['complete', 'restart'],
        // Live poll pushes only re-read the poll.
        \App\Livewire\VotePoll::class => ['liveUpdate'],
    ];
}
