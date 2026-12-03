<?php

use App\Ai\Prompts;
use App\Models\Delegation;
use App\Models\Translation;
use App\Support\Permissions;
use App\Support\ProvisionLanguages;
use App\Support\SourceLanguage;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Volt\Volt;

beforeEach(function () {
    Permissions::install();
    RateLimiter::clear('team-generator:'.sha1('127.0.0.1'));
    config(['olym.team_generator.enabled' => true, 'olym.team_generator.per_ip_per_day' => 5, 'olym.provision.daily_cap' => 100]);
});

function provisionOutcome(string $country): array
{
    $code = Artisan::call('olym:provision', ['--country' => $country, '--perms' => 'grader', '--json' => true]);

    return [$code, json_decode(trim(Artisan::output()), true)];
}

function generateOffered(string $country)
{
    return Volt::test('pages.auth.login')->set('teamCountry', $country)->call('generateTeam');
}

it('lists only offered countries as Country (Language), sorted, and none in the source language', function () {
    $page = $this->get('/login')->assertOk()->assertSee('France (French)')->assertSee('Malaysia (Malay)');
    preg_match_all('/<option value="([A-Z]{3})">([^<]*)<\/option>/', $page->getContent(), $found, PREG_SET_ORDER);
    $labels = [];
    foreach ($found as $row) {
        $labels[$row[1]] = $row[2];
    }

    expect($labels)->toBe(ProvisionLanguages::options())
        ->and($labels)->toHaveKey('FRA')->toHaveKey('MYS')->toHaveKey('CHN')->toHaveKey('JPN')->toHaveKey('RUS');
    foreach (['USA', 'GBR', 'AUS', 'NZL', 'IRL', 'CAN', 'KOR', 'SAU', 'IND'] as $hidden) {
        expect(array_keys($labels))->not->toContain($hidden);
    }
});

it('refuses Korean, Arabic, Indic and the source language from the generator and from olym:provision', function (string $country, string $why) {
    generateOffered($country)->assertHasErrors('teamCountry')->assertSee($why);
    [$code, $out] = provisionOutcome($country);
    expect($code)->toBe(2)->and($out['error'])->toContain($why)->and(Delegation::count())->toBe(0);
})->with([
    'Korean' => ['KOR', 'Korean'],
    'Arabic' => ['SAU', 'Arabic'],
    'Indic' => ['IND', 'Indic'],
    'source language' => ['USA', 'source language'],
]);

it('refuses an unmapped code because its language cannot be printed', function () {
    generateOffered('ZWE')->assertHasErrors('teamCountry')->assertSee('translated and printed');
    [$code, $out] = provisionOutcome('XXX');
    expect($code)->toBe(2)
        ->and($out['error'])->toContain('translated and printed')
        ->and($out['error'])->not->toContain('such as USA');
});

it('stores the mapped language name on a generated team', function () {
    generateOffered('MYS')->assertHasNoErrors();
    $delegation = Delegation::where('code', 'MYS-10')->sole();
    expect($delegation->country_code)->toBe('MYS')
        ->and(Translation::where('delegation_id', $delegation->id)->sole()->language)->toBe('Malay');
});

it('turns a legacy country code into the language name in the translate prompt', function () {
    $legacy = Translation::create([
        'language' => 'MYS',
        'delegation_id' => Delegation::factory()->create()->id,
    ]);
    [$system, $prompt] = Prompts::translate('Hello', $legacy->language);
    expect($system)->toContain('from English')->toContain('into Malay')
        ->and($prompt)->toContain('from English into Malay');

    [, $german] = Prompts::translate('Hello', 'German');
    expect($german)->toContain('into German')->not->toContain('into MYS');
});

it('names every mapped country and language in each locale', function () {
    $starter = [
        'FRA', 'ESP', 'MEX', 'ARG', 'COL', 'CHL', 'PER', 'PRT', 'BRA', 'DEU', 'AUT', 'ITA', 'NLD',
        'POL', 'CZE', 'SVK', 'HUN', 'ROU', 'HRV', 'SVN', 'SRB', 'SWE', 'NOR', 'DNK', 'FIN', 'EST',
        'LVA', 'LTU', 'TUR', 'IDN', 'MYS', 'VNM', 'PHL', 'AZE', 'UZB', 'ALB', 'ISL', 'RUS', 'UKR',
        'BGR', 'BLR', 'KAZ', 'MKD', 'MNG', 'KGZ', 'GRC', 'CYP', 'GEO', 'ARM', 'CHN', 'JPN',
    ];
    $map = ProvisionLanguages::map();
    foreach ($starter as $code) {
        expect($map)->toHaveKey($code);
    }
    expect($map)->not->toHaveKey('KOR')->not->toHaveKey('TWN')->not->toHaveKey('THA')->not->toHaveKey('SAU')
        ->and($map['CYP'])->toBe('Greek')->and($map['PHL'])->toBe('Filipino')->and($map['SRB'])->toBe('Serbian')
        ->and($map['BOL'])->toBe('Spanish')->and($map['BRN'])->toBe('Malay')
        ->and($map['MDA'])->toBe('Romanian')->and($map['LIE'])->toBe('German');

    $codes = array_keys($map);
    $languages = array_values(array_unique($map));
    sort($codes);
    sort($languages);
    foreach (array_keys(config('olym.locales')) as $locale) {
        $countries = array_keys(require base_path("lang/$locale/countries.php"));
        $names = array_keys(require base_path("lang/$locale/languages.php"));
        sort($countries);
        sort($names);
        expect($countries)->toBe($codes)->and($names)->toBe($languages);
    }
});

it('offers an English-speaking country when the source language is not English', function () {
    SourceLanguage::change('French');
    expect(ProvisionLanguages::offered())->toHaveKey('USA')->not->toHaveKey('FRA');

    $this->get('/login')->assertOk()
        ->assertSee('<option value="USA">', false)
        ->assertDontSee('<option value="FRA">', false);

    [$refused, $error] = provisionOutcome('FRA');
    expect($refused)->toBe(2)->and($error['error'])->toContain('source language')->toContain('French');

    generateOffered('USA')->assertHasNoErrors()->assertSee('USA-10');
    expect(Translation::where('delegation_id', Delegation::where('code', 'USA-10')->value('id'))->value('language'))->toBe('English');
});

it('treats another spelling of the source language as the source language', function (string $source, string $hidden) {
    SourceLanguage::change($source);
    expect(ProvisionLanguages::offered())->not->toHaveKey($hidden);
    [$refused, $error] = provisionOutcome($hidden);
    expect($refused)->toBe(2)->and($error['error'])->toContain('source language');
    expect(SourceLanguage::same('Chinese'))->toBe($hidden === 'CHN')
        ->and(SourceLanguage::same('English (US)'))->toBeFalse()
        ->and(SourceLanguage::same(''))->toBeFalse();
})->with([
    ['Français', 'FRA'],
    ['Bahasa Melayu', 'MYS'],
    ['Simplified Chinese', 'CHN'],
    ['es', 'ESP'],
]);

it('renames legacy country-code languages in the data migration and skips a glossary clash', function () {
    $d = Delegation::factory()->create();
    $legacy = Translation::create(['language' => 'MYS', 'delegation_id' => $d->id]);
    $other = Translation::create(['language' => 'Klingon', 'delegation_id' => Delegation::factory()->create()->id]);
    $term = fn (string $lang, string $norm) => DB::table('glossary_terms')->insertGetId([
        'language' => $lang, 'english_term' => $norm, 'english_norm' => $norm, 'translated_term' => 'x',
        'delegation_scope' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $moved = $term('MYS', 'force');
    $clash = $term('MYS', 'mass');
    $term('Malay', 'mass');

    (require database_path('migrations/2026_12_25_000000_name_generated_translation_languages.php'))->up();

    expect($legacy->fresh()->language)->toBe('Malay')
        ->and($other->fresh()->language)->toBe('Klingon')
        ->and(DB::table('glossary_terms')->where('id', $moved)->value('language'))->toBe('Malay')
        ->and(DB::table('glossary_terms')->where('id', $clash)->value('language'))->toBe('MYS');
});

it('offers San Marino, Monaco, Andorra and Turkmenistan with their own language', function (string $code, string $language, string $label) {
    expect(ProvisionLanguages::map())->toHaveKey($code)
        ->and(ProvisionLanguages::map()[$code])->toBe($language)
        ->and(ProvisionLanguages::options()[$code])->toBe($label);
    foreach (array_keys(config('olym.locales')) as $locale) {
        expect(__('countries.'.$code, [], $locale))->not->toBe('countries.'.$code)
            ->and(__('languages.'.$language, [], $locale))->not->toBe('languages.'.$language);
    }

    generateOffered($code)->assertHasNoErrors();
    $delegation = Delegation::where('code', $code.'-10')->sole();
    expect(Translation::where('delegation_id', $delegation->id)->sole()->language)->toBe($language);
})->with([
    ['SMR', 'Italian', 'San Marino (Italian)'],
    ['MCO', 'French', 'Monaco (French)'],
    ['AND', 'Catalan', 'Andorra (Catalan)'],
    ['TKM', 'Turkmen', 'Turkmenistan (Turkmen)'],
]);
