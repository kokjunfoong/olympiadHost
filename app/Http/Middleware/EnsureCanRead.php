<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Read pages need `view` on at least one delegation (or all). Writes are
 * left to their own route permission, so a grader-only grant can still grade.
 */
class EnsureCanRead
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethodSafe() && $request->user()?->cannot('view')) {
            abort(403, __('common.account_no_read_access'));
        }

        return $next($request);
    }
}
