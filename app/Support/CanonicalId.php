<?php

namespace App\Support;

/**
 * Record ids as they arrive from URLs, forms and Livewire calls.
 * Only the canonical spelling of a positive integer counts: `5.0`, `+5`, `5e0`, ` 5` and `05`
 * are refused, because SQLite and MySQL coerce them to row 5 while string checks see a
 * different value, which let them slip past access checks that compare ids.
 */
final class CanonicalId
{
    public const PATTERN = '[1-9][0-9]{0,17}';

    /** The id as an int, or null when the value is not a canonical positive integer. */
    public static function parse(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }
        if (! is_string($value) || preg_match('/\A'.self::PATTERN.'\z/', $value) !== 1 || strlen($value) > 18) {
            return null;
        }

        return (int) $value;
    }

    /** The id as an int; a 404 for anything else (a present but malformed id never falls back to "no id"). */
    public static function orFail(mixed $value): int
    {
        $id = self::parse($value);
        abort_if($id === null, 404);

        return $id;
    }
}
