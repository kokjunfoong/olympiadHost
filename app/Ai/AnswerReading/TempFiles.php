<?php

namespace App\Ai\AnswerReading;

use Illuminate\Support\Facades\File;

/**
 * The scratch folders poppler works in (storage/app/answer-reading/<random>). Each request deletes
 * its own folder; this removes the ones a killed or timed-out request left behind.
 */
final class TempFiles
{
    public static function root(): string
    {
        return storage_path('app/answer-reading');
    }

    /** Deletes entries older than $seconds; returns how many were removed. */
    public static function prune(int $seconds = 3600): int
    {
        if (! is_dir(self::root())) {
            return 0;
        }
        $cutoff = time() - $seconds;
        $removed = 0;
        foreach (array_merge(File::directories(self::root()), File::files(self::root())) as $entry) {
            $path = (string) $entry;
            if (is_link($path) || @filemtime($path) >= $cutoff) {
                continue;
            }
            is_dir($path) ? File::deleteDirectory($path) : File::delete($path);
            $removed++;
        }

        return $removed;
    }

    /**
     * Seconds a sheet read may run: pdfinfo and pdftoppm, then the AI call with its retries on the
     * primary and the fallback model, plus a margin for the rest of the request.
     */
    public static function readTimeLimit(): int
    {
        $ai = (int) config('ai.timeout', 30) * (1 + max(0, (int) config('ai.retries', 1))) * 2;

        return 2 * Poppler::timeout() + $ai + 30;
    }
}
