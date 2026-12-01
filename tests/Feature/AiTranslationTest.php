<?php

use App\Ai\Contracts\AiClient;
use App\Ai\Testing\FakeAiClient;
use App\Models\Delegation;
use App\Models\QuestionTranslation;
use App\Models\Translation;
use App\Models\User;
use Database\Factories\QuestionFactory;

test('the AI endpoint translates, compares and renders without touching the network', function () {
    $fake = new FakeAiClient(['translation' => '<p>Texte nouveau</p>', 'critique' => 'Looks fine overall']);
    $this->app->instance(AiClient::class, $fake);

    $delegation = Delegation::factory()->create(['name' => 'Gaul']);
    $translation = Translation::factory()->create(['delegation_id' => $delegation->id, 'language' => 'French']);
    $question = QuestionFactory::new()->create(['content' => '<p>Original text</p>']);
    $qt = QuestionTranslation::factory()->create([
        'question_id' => $question->id,
        'translation_id' => $translation->id,
        'content' => '<p>Texte ancien</p>',
    ]);
    $leader = User::factory()->create(['role_id' => 3, 'team' => 'gaul']);

    $this->actingAs($leader)->post(route('AItranslation', $qt->id))
        ->assertOk()
        ->assertSee('Texte nouveau', false)
        ->assertSee('Looks fine overall');

    expect(array_column($fake->calls, 'feature'))->toBe(['translation', 'critique']);
    expect($fake->calls[0]['prompt'])->toContain('French')->toContain('<p>Original text</p>');
    expect($fake->calls[1]['prompt'])->toContain('<p>Texte ancien</p>')->toContain('<p>Texte nouveau</p>');
});

test('the AI endpoint is closed to another delegation and never calls the service', function () {
    $fake = new FakeAiClient(['translation' => 'x', 'critique' => 'y']);
    $this->app->instance(AiClient::class, $fake);

    $qt = QuestionTranslation::factory()->create();
    $outsider = User::factory()->create(['role_id' => 3, 'team' => 'Elsewhere']);

    $this->actingAs($outsider)->post(route('AItranslation', $qt->id))->assertForbidden();
    expect($fake->calls)->toBe([]);
});

test('the AI endpoint returns 404 for an unknown question translation', function () {
    $this->app->instance(AiClient::class, new FakeAiClient(['translation' => 'x']));

    $this->actingAs(User::factory()->create(['role_id' => 2]))
        ->post(route('AItranslation', 99999))->assertNotFound();
});
