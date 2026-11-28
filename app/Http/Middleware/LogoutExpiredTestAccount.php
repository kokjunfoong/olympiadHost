<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ends the session of a test account once its users.expires_at has passed (the field
 * olym:expire-test-accounts deletes on), so a live login does not outlast the account
 * until the next scheduled sweep.
 */
class LogoutExpiredTestAccount
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && $user->expires_at && now()->gte($user->expires_at)) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            $message = __('common.test_account_expired');
            if ($request->expectsJson() || $request->hasHeader('X-Livewire')) {
                abort(401, $message);
            }

            return redirect()->route('login')->with('status', $message);
        }

        return $next($request);
    }
}
