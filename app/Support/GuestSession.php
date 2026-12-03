<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Marks a session opened by "Enter as guest". Every guest shares one account row, so per-visitor
 * state (language, tour) lives in the session while this flag is set, never on that row.
 */
final class GuestSession
{
    public const KEY = 'guest_login';

    public const TOUR_DONE = 'guest_tour_done';

    public static function start(Request $request): void
    {
        $request->session()->put(self::KEY, true);
    }

    public static function active(?Request $request = null): bool
    {
        if ($request !== null) {
            return $request->hasSession() && $request->session()->get(self::KEY) === true && $request->user() !== null;
        }

        return session(self::KEY) === true && auth()->check();
    }
}
