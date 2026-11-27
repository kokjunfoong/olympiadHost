<?php

namespace App\Providers;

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
