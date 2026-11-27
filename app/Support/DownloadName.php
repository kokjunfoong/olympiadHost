<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Builds a Content-Disposition filename from user-controlled parts (titles, serial numbers):
 * slugged ASCII only, a fixed extension and a fallback when nothing usable is left, so quotes,
 * slashes, CR/LF or non-ASCII text can neither break the header nor make the download fail.
 */
class DownloadName
{
    public static function make(array $parts, string $extension, string $fallback = 'download'): string
    {
        $slug = collect($parts)
            // Str::slug without the lower-casing, so serials like MIN001 keep their case.
            ->map(fn ($p) => trim((string) preg_replace('/[^A-Za-z0-9]+/', '-', Str::ascii((string) $p)), '-'))
            ->filter()
            ->implode('_');
        $slug = Str::limit($slug, 120, '');

        return ($slug !== '' ? $slug : Str::slug($fallback)).'.'.ltrim($extension, '.');
    }
}
