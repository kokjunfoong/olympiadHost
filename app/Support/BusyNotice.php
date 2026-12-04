<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

/**
 * Shows a "site is busy" strip while the server's CPU is saturated. The 1-minute load
 * average is read at most every 15 seconds and shared by all requests through the cache.
 */
final class BusyNotice
{
    /** Tests set this to fake the load average. */
    public static ?\Closure $loadReader = null;

    public static function active(): bool
    {
        $threshold = (float) config('olym.busy_load');
        $reader = self::$loadReader ?? (function_exists('sys_getloadavg') ? fn () => sys_getloadavg() : null);
        if ($threshold <= 0 || $reader === null) {
            return false;
        }

        return Cache::remember('olym.busy-notice', 15, function () use ($threshold, $reader) {
            $load = $reader();

            return is_array($load) && $load[0] >= $threshold;
        });
    }
}
