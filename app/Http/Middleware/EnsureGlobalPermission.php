<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tournament-wide actions (results, exam content, user and delegation admin):
 * the permission must be granted on every delegation, not on a single one.
 */
class EnsureGlobalPermission
{
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $user = $request->user();
        abort_unless($user && collect($permissions)->contains(fn ($p) => $user->isGloballyGranted($p)), 403, __('common.global_permission_needed'));

        return $next($request);
    }
}
