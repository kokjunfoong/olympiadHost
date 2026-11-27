<?php

namespace App\Providers;

use App\Ai\Contracts\AiClient;
use App\Ai\Contracts\AiTransport;
use App\Ai\ManagedAiClient;
use App\Ai\PrismTransport;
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
        $this->app->bind(AiTransport::class, PrismTransport::class);
        $this->app->bind(AiClient::class, ManagedAiClient::class);
        $this->app->singleton(\App\Ai\ModelAllowlist::class);

        if (env(key: 'APP_ENV') !== 'local') {
            URL::forceScheme(scheme: 'https');
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Schema::defaultStringLength(191);

        // Read-only users may run no Livewire action except these; deny by
        // default so a new write action cannot slip past (ReadOnlyGuard
        // lets the shared livewire/update endpoint through for this check).
        \Livewire\on('call', function ($component, string $method) {
            $user = auth()->user();
            if ($user && $user->isReadOnly() && ! in_array($method, self::READ_ONLY_LIVEWIRE_ACTIONS, true)) {
                abort(403, 'This account is read-only.');
            }
        });
    }

    public const READ_ONLY_LIVEWIRE_ACTIONS = ['logout', '$refresh', '$set'];
}
