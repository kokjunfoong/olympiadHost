<?php

namespace App\Http\Middleware;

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
        $candidates = [$request->user()?->locale, $request->hasSession() ? $request->session()->get('locale') : null];

        foreach ($candidates as $locale) {
            if (self::allowed($locale)) {
                app()->setLocale($locale);
                break;
            }
        }

        return $next($request);
    }
}
