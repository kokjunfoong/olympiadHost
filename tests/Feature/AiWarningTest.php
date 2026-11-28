<?php

use App\Ai\Contracts\AiClient;
use App\Ai\Testing\FakeAiClient;
use App\Models\Delegation;
use App\Models\QuestionTranslation;
use App\Models\Section;
use App\Models\Student;
use App\Models\Submission;
use App\Models\Translation;
use App\Models\User;
use Database\Factories\QuestionFactory;

const AI_WARNING = 'DO NOT ENTER ANY PERSONAL OR SENSITIVE DATA. Text you send to the AI features goes to third-party AI providers, which may store it or use it for training.';

test('the translation editor and compare panel warn only when AI translation is available', function () {
    $delegation = Delegation::factory()->create();
    $translation = Translation::factory()->create(['delegation_id' => $delegation->id, 'language' => 'French']);
    $qt = QuestionTranslation::factory()->create([
        'question_id' => QuestionFactory::new()->create()->id,
        'translation_id' => $translation->id,
    ]);
    $leader = User::factory()->create(['role_id' => 3, 'team' => $delegation->code]);
    $url = route('question-translation.editor', $qt->id);

    config(['ai.features.translation.provider' => 'none']);
    $this->actingAs($leader)->get($url)->assertOk()
        ->assertDontSee('Generate AI Translation')
        ->assertDontSee('data-ai-warning', false);

    $this->app->instance(AiClient::class, new FakeAiClient(['translation' => 'x']));
    $html = $this->actingAs($leader)->get($url)->assertOk()
        ->assertSee('Generate AI Translation')
        ->assertSee('Compare models')
        ->assertSee(AI_WARNING, false)
        ->getContent();
    expect(substr_count($html, 'data-ai-warning'))->toBe(2);

    $leader->forceFill(['ai_disabled' => true])->save();
    $this->actingAs($leader->fresh())->get($url)->assertOk()
        ->assertDontSee('Generate AI Translation')
        ->assertDontSee('data-ai-warning', false);
});

test('the help chat warns only while the chat is available', function () {
    $delegation = Delegation::factory()->create();
    $user = User::factory()->withoutRole()->create();
    $user->grantRole('translator', $delegation);
    config([
        'prism.providers.openai.api_key' => 'sk-test',
        'ai.features.help_chat.provider' => 'openai',
        'ai.features.help_chat.model' => 'gpt-4o-mini',
        'ai.features.help_chat.fallback_provider' => 'none',
    ]);

    $html = $this->actingAs($user)->get('/dashboard')->assertOk()
        ->assertSee('help-chat-title', false)
        ->assertSee(AI_WARNING, false)
        ->getContent();
    expect(substr_count($html, 'data-ai-warning'))->toBe(1);

    config(['ai.features.help_chat.provider' => 'none']);
    $this->actingAs($user)->get('/dashboard')->assertOk()->assertDontSee('data-ai-warning', false);

    config(['ai.features.help_chat.provider' => 'openai']);
    $user->forceFill(['ai_disabled' => true])->save();
    $this->actingAs($user->fresh())->get('/dashboard')->assertOk()->assertDontSee('data-ai-warning', false);
});

test('comment grouping warns only when the categorize control is shown', function () {
    $question = QuestionFactory::new()->create();
    $admin = User::factory()->create(['role_id' => 2]);
    $url = route('comment.show', $question->id);

    $this->actingAs($admin)->get($url)->assertOk()
        ->assertDontSee('Categorize Comments')
        ->assertDontSee('data-ai-warning', false);

    $this->app->instance(AiClient::class, new FakeAiClient(['comment_grouping' => 'x']));
    $this->actingAs($admin)->get($url)->assertOk()
        ->assertSee('Categorize Comments')
        ->assertSee(AI_WARNING, false);

    $admin->forceFill(['ai_disabled' => true])->save();
    $this->actingAs($admin->fresh())->get($url)->assertOk()->assertDontSee('data-ai-warning', false);
});

test('answer reading warns only when the read control is shown', function () {
    $section = Section::factory()->create();
    $delegation = Delegation::factory()->create();
    $student = Student::factory()->create(['delegation_id' => $delegation->id]);
    Submission::create(['student_id' => $student->id, 'section_id' => $section->id, 'file' => 'submissions/sheet.pdf']);
    $examiner = User::factory()->withoutRole()->create();
    $examiner->grantPermission('view', $delegation);
    $examiner->grantPermission('grade', $delegation);
    config([
        'prism.providers.openai.api_key' => 'sk-test',
        'ai.features.answer_reading.provider' => 'openai',
        'ai.features.answer_reading.model' => 'gpt-4o',
        'ai.features.answer_reading.fallback_provider' => 'none',
    ]);
    $url = route('moderation.show', [$delegation->id, $section->id]);

    $this->actingAs($examiner)->get($url)->assertOk()
        ->assertSee('Read answer sheet')
        ->assertSee(AI_WARNING, false);

    config(['ai.features.answer_reading.provider' => 'none']);
    $this->actingAs($examiner)->get($url)->assertOk()
        ->assertDontSee('Read answer sheet')
        ->assertDontSee('data-ai-warning', false);

    config(['ai.features.answer_reading.provider' => 'openai']);
    $examiner->forceFill(['ai_disabled' => true])->save();
    $this->actingAs($examiner->fresh())->get($url)->assertOk()->assertDontSee('data-ai-warning', false);
});

test('the warning keeps the English sentence and adds a translation under other locales', function () {
    app()->setLocale('fr');
    $html = \Illuminate\Support\Facades\Blade::render('<x-ai-warning />');
    expect($html)->toContain(AI_WARNING)
        ->and($html)->toContain(e(__('ai.warning_translated')))
        ->and(__('ai.warning_translated'))->not->toBe(AI_WARNING);

    app()->setLocale('en');
    expect(substr_count(\Illuminate\Support\Facades\Blade::render('<x-ai-warning />'), 'data-ai-warning-translated'))->toBe(0);
});
