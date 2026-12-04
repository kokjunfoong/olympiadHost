<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

/**
 * Shows a "site is busy" strip while the server's CPUs are nearly all in use. The load
 * average lags minutes behind a burst, so this compares two /proc/stat samples instead:
 * the share of CPU time spent busy since the previous sample, taken at most every 15 s
 * and shared by all requests through the cache.
 */
final class BusyNotice
{
    /** Tests set this to fake /proc/stat: returns [busy jiffies, total jiffies] or null. */
    public static ?\Closure $cpuReader = null;

    public static function active(): bool
    {
        $threshold = (float) config('olym.busy_cpu');
        if ($threshold <= 0) {
            return false;
        }

        return Cache::remember('olym.busy-notice', 15, function () use ($threshold) {
            $now = (self::$cpuReader ?? self::readProcStat(...))();
            if ($now === null) {
                return false;
            }
            $prev = Cache::get('olym.busy-cpu-sample');
            Cache::put('olym.busy-cpu-sample', $now, 300);
            if (! is_array($prev) || $now[1] <= $prev[1]) {
                return false;
            }

            return 100 * ($now[0] - $prev[0]) / ($now[1] - $prev[1]) >= $threshold;
        });
    }

    /** @return array{0:int,1:int}|null */
    private static function readProcStat(): ?array
    {
        $lines = @file('/proc/stat', FILE_IGNORE_NEW_LINES);
        $line = is_array($lines) ? (string) ($lines[0] ?? '') : '';
        if (! str_starts_with($line, 'cpu ')) {
            return null;
        }
        $f = array_map('intval', preg_split('/\s+/', trim(substr($line, 4))));
        $total = array_sum(array_slice($f, 0, 8));
        $idle = ($f[3] ?? 0) + ($f[4] ?? 0);

        return [$total - $idle, $total];
    }
}
