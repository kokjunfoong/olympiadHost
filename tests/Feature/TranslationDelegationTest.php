<?php

use App\Models\Delegation;
use App\Models\QuestionTranslation;
use App\Models\Translation;
use App\Models\User;

beforeEach(function () {
    $this->delegation = Delegation::factory()->create(['name' => 'Narnia']);
    $this->translation = Translation::factory()->create(['delegation_id' => $this->delegation->id]);
    $this->url = route('translation.sections', $this->translation->id);
});

test('a leader whose team matches the delegation gets in, ignoring case', function (string $team) {
    $user = User::factory()->create(['role_id' => 3, 'team' => $team]);

    $this->actingAs($user)->get($this->url)->assertOk();
})->with(['Narnia', 'NARNIA', 'narnia']);

test('a user from another delegation gets 403', function () {
    $user = User::factory()->create(['role_id' => 3, 'team' => 'Atlantis']);

    $this->actingAs($user)->get($this->url)->assertForbidden();
});

test('a user without a team gets 403', function () {
    $user = User::factory()->create(['role_id' => 3, 'team' => null]);

    $this->actingAs($user)->get($this->url)->assertForbidden();
});

test('host and admin get in regardless of team', function (int $role) {
    $user = User::factory()->create(['role_id' => $role, 'team' => 'Atlantis']);

    $this->actingAs($user)->get($this->url)->assertOk();
})->with([1, 2]);

test('an unknown translation id returns 404', function () {
    $user = User::factory()->create(['role_id' => 3, 'team' => 'Narnia']);

    $this->actingAs($user)->get(route('translation.sections', 99999))->assertNotFound();
});

test('guests are sent to login', function () {
    $this->get($this->url)->assertRedirect('/login');
});

test('the check also works through a question translation id', function () {
    $qt = QuestionTranslation::factory()->create(['translation_id' => $this->translation->id]);
    $url = route('AItranslation', $qt->id);

    $this->actingAs(User::factory()->create(['role_id' => 3, 'team' => 'Atlantis']))
        ->post($url)->assertForbidden();
});
