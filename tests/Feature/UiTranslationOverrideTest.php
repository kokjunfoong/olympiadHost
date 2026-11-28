<?php

use App\Models\AuditEvent;
use App\Models\UiTranslation;
use App\Models\User;
use App\Support\Translation\DbOverrideLoader;
use Illuminate\Support\Facades\Cache;

beforeEach(function () {
    Cache::flush();
    $this->host = User::factory()->create(['role_id' => 1]);
});

function saveText($test, User $by, string $locale, string $key, ?string $value)
{
    return $test->actingAs($by)->from(route('ui-translations.index'))->post(route('ui-translations.update'), ['locale' => $locale, 'key' => $key, 'value' => $value]);
}

test('the file value shows until the database overrides it, then the override wins and the cache is cleared on save', function () {
    expect(__('nav.dashboard', [], 'fr'))->toBe('Tableau de bord');
    saveText($this, $this->host, 'fr', 'nav.dashboard', 'Accueil')->assertSessionHasNoErrors();
    expect(__('nav.dashboard', [], 'fr'))->toBe('Accueil')
        ->and(__('nav.dashboard', [], 'es'))->toBe('Panel')
        ->and(UiTranslation::where('locale', 'fr')->where('key', 'nav.dashboard')->value('updated_by'))->toBe($this->host->id);
    expect(AuditEvent::where('action', 'ui_translation.update')->count())->toBe(1);

    saveText($this, $this->host, 'fr', 'nav.dashboard', 'Tableau')->assertSessionHasNoErrors();
    expect(__('nav.dashboard', [], 'fr'))->toBe('Tableau');

    saveText($this, $this->host, 'fr', 'nav.dashboard', '')->assertSessionHasNoErrors();
    expect(__('nav.dashboard', [], 'fr'))->toBe('Tableau de bord')->and(UiTranslation::count())->toBe(0);
});

test('an override is cached per locale and group', function () {
    UiTranslation::create(['locale' => 'fr', 'key' => 'nav.menu', 'value' => 'Carte']);
    expect(DbOverrideLoader::overrides('fr', 'nav'))->toBe(['menu' => 'Carte']);
    UiTranslation::query()->update(['value' => 'Stale']);
    expect(DbOverrideLoader::overrides('fr', 'nav'))->toBe(['menu' => 'Carte']);
});

test('an overridden word shows on a page for a user of that language', function () {
    $user = User::factory()->create(['role_id' => 1]);
    $user->forceFill(['locale' => 'fr'])->save();
    saveText($this, $this->host, 'fr', 'nav.results', 'Classement');
    $this->actingAs($user->fresh())->get(route('profile'))->assertOk()->assertSee('Classement');
});

test('html and lost placeholders are rejected and nothing is stored', function (string $key, string $value) {
    saveText($this, $this->host, 'fr', $key, $value)->assertSessionHasErrors('value');
    expect(UiTranslation::count())->toBe(0);
})->with([
    ['nav.menu', '<b>Menu</b>'],
    ['nav.menu', 'Menu <script>alert(1)</script>'],
    ['common.this_password_reset_link_will', 'Lien sans variable'],
]);

test('an unknown key or locale is refused', function () {
    saveText($this, $this->host, 'fr', 'nav.nope', 'x')->assertStatus(422);
    saveText($this, $this->host, 'de', 'nav.menu', 'x')->assertSessionHasErrors('locale');
    expect(UiTranslation::count())->toBe(0);
});

test('a value is escaped on output', function () {
    UiTranslation::create(['locale' => 'fr', 'key' => 'nav.menu', 'value' => '<i>x</i>']);
    $user = User::factory()->create(['role_id' => 1]);
    $user->forceFill(['locale' => 'fr'])->save();
    $this->actingAs($user->fresh())->get(route('profile'))->assertDontSee('<i>x</i>', false);
});

test('only the host reaches the editor and its save', function () {
    $leader = User::factory()->create(['role_id' => 3, 'team' => 'USA']);
    $this->actingAs($leader)->get(route('ui-translations.index'))->assertForbidden();
    saveText($this, $leader, 'fr', 'nav.menu', 'Carte')->assertForbidden();
    expect(UiTranslation::count())->toBe(0);
    $this->actingAs($this->host)->get(route('ui-translations.index', ['locale' => 'fr', 'q' => 'Menu']))->assertOk()->assertSee('nav.menu');
    $this->actingAs($this->host)->get(route('ui-translations.index', ['locale' => 'fr', 'missing' => 1]))->assertOk();
});
