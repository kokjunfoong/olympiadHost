<?php

namespace App\Providers;

use App\Ai\Contracts\AiClient;
use App\Ai\Contracts\AiTransport;
use App\Ai\ManagedAiClient;
use App\Ai\ModelAllowlist;
use App\Ai\PrismTransport;
use App\Ai\Testing\DemoAi;
use App\Ai\Testing\DemoTransport;
use App\Ai\UserKeys;
use App\Livewire\AiDefaults;
use App\Livewire\AiModelPicker;
use App\Livewire\HelpChat;
use App\Livewire\Tour;
use App\Livewire\VotePoll;
use App\Support\Translation\DbOverrideLoader;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Livewire\Features\SupportEvents\SupportEvents;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Decided on each resolve, so the local-only guard is read from the live config.
        $this->app->bind(AiTransport::class, fn () => DemoAi::active() ? new DemoTransport : $this->app->make(PrismTransport::class));
        $this->app->bind(AiClient::class, ManagedAiClient::class);
        $this->app->singleton(ModelAllowlist::class);
        // One read of the user's own keys per request, so the limit check and the call agree.
        $this->app->scoped(UserKeys::class);
        $this->app->extend('translation.loader', fn ($loader) => new DbOverrideLoader($loader));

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
                    $method = SupportEvents::getListenerMethodName($component, $params[0] ?? '');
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
            ->subject(__('common.site_reset_the_password_of', ['site' => $site, 'username' => $notifiable->username]))
            ->line(__('common.someone_asked_to_reset_the', ['site' => $site, 'username' => $notifiable->username]))
            ->action(__('common.reset_password'), $url)
            ->line(__('common.this_password_reset_link_will', ['count' => $minutes]))
            ->line(__('common.if_you_did_not_request'));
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
     * The AI default actions write only that user's own user_ai_defaults row.
     */
    public const READ_ONLY_COMPONENT_ACTIONS = [
        HelpChat::class => ['ask', 'clear', 'setDefault', 'clearDefault'],
        AiModelPicker::class => ['setDefault', 'clearDefault'],
        AiDefaults::class => ['clearDefault'],
        Tour::class => ['complete', 'restart'],
        // Live poll pushes only re-read the poll.
        VotePoll::class => ['liveUpdate'],
    ];
}
