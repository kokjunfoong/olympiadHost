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
    public const ALLOWED_ROUTES = ['logout', 'livewire.update'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ! $request->isMethodSafe() && $user->isReadOnly()
            && ! in_array($request->route()?->getName(), self::ALLOWED_ROUTES, true)
            && ! str_ends_with($request->path(), 'livewire/update')) {
            abort(403, 'This account is read-only.');
        }

        return $next($request);
    }
}
