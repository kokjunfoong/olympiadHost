<?php

function flatLang(array $a, string $p = ''): array
{
    $o = [];
    foreach ($a as $k => $v) {
        is_array($v) ? $o += flatLang($v, "$p$k.") : $o["$p$k"] = $v;
    }

    return $o;
}

function langGroups(string $locale): array
{
    $o = [];
    foreach (glob(base_path("lang/$locale/*.php")) as $f) {
        foreach (flatLang(require $f) as $k => $v) {
            $o[basename($f, '.php').'.'.$k] = $v;
        }
    }

    return $o;
}

function placeholders(string $s): array
{
    preg_match_all('/:[A-Za-z_]+/', $s, $m);
    sort($m[0]);

    return $m[0];
}

it('has exactly the English keys in every configured locale', function (string $locale) {
    $en = langGroups('en');
    $other = langGroups($locale);

    expect(array_keys(array_diff_key($en, $other)))->toBe([], "missing in $locale")
        ->and(array_keys(array_diff_key($other, $en)))->toBe([], "extra in $locale");
    foreach ($en as $k => $v) {
        expect(placeholders((string) $other[$k]))->toBe(placeholders((string) $v), "placeholders of $k in $locale");
    }
})->with(['zh_CN', 'ms', 'es', 'fr']);

it('lists a lang directory for every configured locale', function () {
    foreach (array_keys(config('olym.locales')) as $l) {
        expect(is_dir(base_path("lang/$l")))->toBeTrue();
    }
});
