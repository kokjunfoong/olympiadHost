<?php

namespace App\Support\Translation;

/** The key set of the English files, flattened to "group.key", for the in-app editor. */
final class UiStrings
{
    /** @return array<string,string> */
    public static function english(): array
    {
        $out = [];
        foreach (glob(lang_path('en/*.php')) ?: [] as $file) {
            self::flatten(require $file, basename($file, '.php').'.', $out);
        }

        return $out;
    }

    /** @return array<string,string> */
    public static function fromFile(string $locale): array
    {
        $out = [];
        foreach (glob(lang_path("$locale/*.php")) ?: [] as $file) {
            self::flatten(require $file, basename($file, '.php').'.', $out);
        }

        return $out;
    }

    /** @return list<string> */
    public static function placeholders(string $s): array
    {
        preg_match_all('/:[A-Za-z_]+/', $s, $m);
        sort($m[0]);

        return $m[0];
    }

    private static function flatten(array $a, string $prefix, array &$out): void
    {
        foreach ($a as $k => $v) {
            is_array($v) ? self::flatten($v, "$prefix$k.", $out) : $out["$prefix$k"] = (string) $v;
        }
    }
}
