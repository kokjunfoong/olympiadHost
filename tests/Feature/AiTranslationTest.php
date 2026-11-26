<?php

use App\Models\Delegation;
use App\Models\QuestionTranslation;
use App\Models\Translation;
use App\Models\User;
use App\Services\ChatGPTService;
use Database\Factories\QuestionFactory;

// TranslationController builds its ChatGPTService with `new`, so the container
// cannot swap it. The route caches its controller instance, so the mock is
// pushed into that instance by reflection before the request is made.
function swapChatGptService(ChatGPTService $service): void
{
    $controller = app('router')->getRoutes()->getByName('AItranslation')->getController();
    $property = new ReflectionProperty($controller, 'chatGPTService');
    $property->setAccessible(true);
    $property->setValue($controller, $service);
}

test('the AI endpoint translates, compares and renders without touching the network', function () {
    $service = Mockery::mock(ChatGPTService::class);
    $service->shouldReceive('translate')->once()
        ->with('<p>Original text</p>', 'French')->andReturn('<p>Texte nouveau</p>');
    $service->shouldReceive('compareTranslations')->once()
        ->with('<p>Original text</p>', '<p>Texte ancien</p>', '<p>Texte nouveau</p>')
        ->andReturn('Looks fine overall');
    swapChatGptService($service);

    $delegation = Delegation::factory()->create(['name' => 'Gaul']);
    $translation = Translation::factory()->create(['delegation_id' => $delegation->id, 'language' => 'French']);
    $question = QuestionFactory::new()->create(['content' => '<p>Original text</p>']);
    $qt = QuestionTranslation::factory()->create([
        'question_id' => $question->id,
        'translation_id' => $translation->id,
        'content' => '<p>Texte ancien</p>',
    ]);
    $leader = User::factory()->create(['role_id' => 3, 'team' => 'gaul']);

    $this->actingAs($leader)->get(route('AItranslation', $qt->id))
        ->assertOk()
        ->assertSee('Texte nouveau', false)
        ->assertSee('Looks fine overall');
});

test('the AI endpoint is closed to another delegation and never calls the service', function () {
    $service = Mockery::mock(ChatGPTService::class);
    $service->shouldReceive('translate')->never();
    $service->shouldReceive('compareTranslations')->never();
    swapChatGptService($service);

    $qt = QuestionTranslation::factory()->create();
    $outsider = User::factory()->create(['role_id' => 3, 'team' => 'Elsewhere']);

    $this->actingAs($outsider)->get(route('AItranslation', $qt->id))->assertForbidden();
});

test('the AI endpoint returns 404 for an unknown question translation', function () {
    $service = Mockery::mock(ChatGPTService::class);
    $service->shouldReceive('translate')->never();
    swapChatGptService($service);

    $this->actingAs(User::factory()->create(['role_id' => 2]))
        ->get(route('AItranslation', 99999))->assertNotFound();
});
