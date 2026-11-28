<?php

use App\Models\User;

test('a guest picks a language that sticks in the session and sets the html lang', function () {
    $this->post(route('locale.update'), ['locale' => 'fr'])->assertRedirect();
    $this->get('/login')->assertOk()->assertSee('<html lang="fr"', false)->assertSee('Se connecter');
});

test('a signed-in user saves the language on the account', function () {
    $user = User::factory()->create(['role_id' => 1]);
    $this->actingAs($user)->post(route('locale.update'), ['locale' => 'ms'])->assertRedirect();
    expect($user->fresh()->locale)->toBe('ms');
    $this->actingAs($user->fresh())->get(route('profile'))->assertOk()->assertSee('<html lang="ms"', false);
});

test('the saved account language beats the session one', function () {
    $user = User::factory()->create(['role_id' => 1]);
    $user->forceFill(['locale' => 'es'])->save();
    $this->actingAs($user)->withSession(['locale' => 'fr'])->get(route('profile'))->assertSee('<html lang="es"', false);
});

test('an unknown locale is refused and changes nothing', function (string $bad) {
    $user = User::factory()->create(['role_id' => 1]);
    $this->actingAs($user)->post(route('locale.update'), ['locale' => $bad])->assertStatus(422);
    expect($user->fresh()->locale)->toBeNull();
    $this->get(route('profile'))->assertSee('<html lang="en"', false);
})->with(['de', '../en', '', 'EN']);

test('a stored locale that is no longer configured falls back to the default', function () {
    $user = User::factory()->create(['role_id' => 1]);
    $user->forceFill(['locale' => 'xx'])->save();
    $this->actingAs($user)->get(route('profile'))->assertOk()->assertSee('<html lang="en"', false);
});
