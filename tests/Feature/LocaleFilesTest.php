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

it('translates the interface instead of copying English', function (string $locale) {
    $properNouns = ['OlymProject', 'Olym', 'Groq', 'OpenAI', 'OpenRouter', 'Mistral', 'Gemini', 'Anthropic', 'Claude', 'Cloudflare', 'LaTeX', 'Markdown', 'CSV', 'PDF', 'JPG', 'PNG', 'CKEditor', 'Livewire', 'Laravel', 'ISO 3166-1 alpha-3'];
    $sameNames = ['countries.SMR', 'countries.MCO', 'countries.AND', 'countries.TKM'];
    $en = langGroups('en');
    $other = langGroups($locale);
    $checked = 0;
    $same = [];
    foreach ($en as $k => $v) {
        $v = trim((string) $v);
        if ($k === 'ai.warning' || mb_strlen($v) <= 3 || in_array($v, $properNouns, true) || in_array($k, $sameNames, true)) {
            continue;
        }
        $checked++;
        if (trim((string) ($other[$k] ?? '')) === $v) {
            $same[] = $k;
        }
    }

    expect($checked)->toBeGreaterThan(100)
        ->and(count($same) / $checked)->toBeLessThanOrEqual(0.05, "$locale copies English in ".count($same)." of $checked values: ".implode(', ', array_slice($same, 0, 25)));
})->with(['zh_CN', 'ms', 'es', 'fr']);
