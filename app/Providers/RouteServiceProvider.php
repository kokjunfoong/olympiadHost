<?php

namespace App\Providers;

use App\Support\CanonicalId;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * The path to your application's "home" route.
     *
     * Typically, users are redirected here after authentication.
     *
     * @var string
     */
    public const HOME = '/dashboard';

    /** Route parameters that carry a record id (see CanonicalId). */
    public const ID_PARAMETERS = [
        'id', 'section', 'sectionId', 'section_id', 'question', 'questionId', 'question_id',
        'translationId', 'questionTranslation', 'questionTranslationId', 'delegation', 'delegation_id',
        'submission', 'reading', 'page', 'pageId', 'poll', 'option', 'user', 'student',
    ];

    /** Where a login, sign-up or verified email lands: the Showcase page, or the dashboard with OLYM_LANDING=dashboard. */
    public static function home(): string
    {
        return config('olym.landing') === 'dashboard' ? self::HOME : '/showcase';
    }

    /**
     * Define your route model bindings, pattern filters, and other route configuration.
     */
    public function boot(): void
    {
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        // Every record id in a URL must be the canonical spelling of a positive integer, so a
        // `5.0` or `+5` 404s before any check can read it differently from the database.
        foreach (self::ID_PARAMETERS as $name) {
            Route::pattern($name, CanonicalId::PATTERN);
        }

        $this->routes(function () {
            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/api.php'));

            Route::middleware('web')
                ->group(base_path('routes/web.php'));
        });
    }
}
