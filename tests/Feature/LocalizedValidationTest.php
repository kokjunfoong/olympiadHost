<?php

use App\Models\User;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;

test('validation messages and field names follow the locale', function () {
    app()->setLocale('fr');
    $v = validator(['name' => ''], ['name' => 'required', 'age' => 'required|integer|min:10']);

    expect($v->errors()->first('name'))->toBe('Le champ nom est obligatoire.')
        ->and($v->errors()->first('age'))->toBe('Le champ âge est obligatoire.');

    app()->setLocale('en');
    expect(validator([], ['name' => 'required'])->errors()->first('name'))->toBe('The name field is required.');
});

test('a student form error is shown once and its labels are translated', function () {
    $host = User::factory()->create(['role_id' => 1]);
    $host->forceFill(['locale' => 'fr'])->save();
    $errors = (new ViewErrorBag)->put('default', new MessageBag(['name' => ['Oops']]));

    $html = $this->actingAs($host)->withSession(['errors' => $errors])->get(route('student.create'))->assertOk()->assertSee('Âge (10-25)')->getContent();

    expect(substr_count($html, 'Oops'))->toBe(1);
});
