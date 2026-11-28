<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Second wall behind the per-route permissions: a read-only user gets 403 on
 * any write request, so a route added without a `can:` check still cannot be
 * used by them. Livewire calls are checked per method in AppServiceProvider.
 */
class ReadOnlyGuard
{
    /** Livewire 3 names its update route 'default.livewire.update'; older versions 'livewire.update'. */
    public const ALLOWED_ROUTES = ['logout', 'locale.update', 'livewire.update', 'default.livewire.update'];

    /** Subscribing to a live channel writes nothing; the channel callback decides who may listen. */
    public const ALLOWED_PATHS = ['broadcasting/auth'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ! $request->isMethodSafe() && $user->isReadOnly()
            && ! in_array($request->route()?->getName(), self::ALLOWED_ROUTES, true)
            && ! in_array($request->path(), self::ALLOWED_PATHS, true)) {
            abort(403, __('common.account_read_only'));
        }

        return $next($request);
    }
}
