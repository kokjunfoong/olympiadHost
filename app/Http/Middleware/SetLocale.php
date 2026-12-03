<?php

namespace App\Http\Middleware;

use App\Support\GuestSession;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Picks the UI language: the signed-in user's saved choice, else the session's, else the app default; only configured locales count. */
class SetLocale
{
    public static function allowed(?string $locale): bool
    {
        return is_string($locale) && array_key_exists($locale, config('olym.locales', []));
    }

    public function handle(Request $request, Closure $next): Response
    {
        $session = $request->hasSession() ? $request->session()->get('locale') : null;
        // A guest session shares its account row with other guests, so only its own session choice counts.
        $candidates = GuestSession::active($request) ? [$session] : [$request->user()?->locale, $session];

        foreach ($candidates as $locale) {
            if (self::allowed($locale)) {
                app()->setLocale($locale);
                break;
            }
        }

        return $next($request);
    }
}
