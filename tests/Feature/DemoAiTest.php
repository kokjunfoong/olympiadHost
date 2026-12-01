<?php

use App\Ai\Contracts\AiClient;
use App\Ai\Contracts\AiTransport;
use App\Ai\ModelAllowlist;
use App\Ai\PrismTransport;
use App\Ai\ProviderKeys;
use App\Ai\Testing\DemoAi;
use App\Ai\Testing\DemoTransport;
use App\Livewire\HelpChat;
use App\Livewire\TranslationCompare;
use App\Models\AiFeatureSetting;
use App\Models\AiUsageLog;
use App\Models\AnswerReading;
use App\Models\Comment;
use App\Models\Question;
use App\Models\ShowcaseItem;
use App\Support\Showcase\DemoLogins;
use App\Support\Showcase\ShowcaseCards;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;

const DEMO_AI_FEATURES = ['translation', 'critique', 'comment_grouping', 'help_chat', 'answer_reading'];

afterEach(function () {
    foreach (File::directories(public_path('pdfs')) as $dir) {
        File::deleteDirectory($dir);
    }
});

function demoAiWorld(): void
{
    config(['ai.fake_transport' => true]);
    Storage::fake('public');
    Storage::fake(config('submissions.disk'));
    test()->artisan('olym:demo', ['--students' => 2])->assertExitCode(0)->expectsOutputToContain('Demo AI models seeded');
    // The tournament scenario leaves its own AI client bound in this process; a fresh process (the server) never sees it.
    app()->forgetInstance(AiClient::class);
    foreach (Route::getRoutes() as $route) {
        $route->flushController();
    }
}

it('seeds every feature with two or more approved models, vision ones for answer reading, and no provider keys', function () {
    demoAiWorld();
    $this->app->forgetInstance(AiClient::class);

    foreach (DEMO_AI_FEATURES as $feature) {
        expect(app(AiClient::class)->available($feature))->toBeTrue($feature)
            ->and(app(ModelAllowlist::class)->for($feature)->count())->toBeGreaterThanOrEqual(2);
    }
    expect(app(ModelAllowlist::class)->for('translation')->count())->toBe(3)
        ->and(app(AiTransport::class))->toBeInstanceOf(DemoTransport::class);
})->group('simulation');

it('is refused outside local and testing, whatever the env file says', function () {
    config(['ai.fake_transport' => true]);
    app()->detectEnvironment(fn () => 'production');

    expect(DemoAi::active())->toBeFalse()
        ->and(ProviderKeys::isSet('openai'))->toBeFalse()
        ->and(app(AiTransport::class))->toBeInstanceOf(PrismTransport::class);

    app()->detectEnvironment(fn () => 'local');
    expect(DemoAi::active())->toBeTrue()->and(app(AiTransport::class))->toBeInstanceOf(DemoTransport::class);
});

it('olym:demo seeds nothing AI-related without the fake transport or --fake-ai', function () {
    Storage::fake('public');
    Storage::fake(config('submissions.disk'));
    $this->artisan('olym:demo', ['--students' => 2])->assertExitCode(0)->doesntExpectOutputToContain('Demo AI models seeded');
    expect(AiFeatureSetting::count())->toBe(0);
})->group('simulation');

it('shows every AI card as usable and the pages show the AI buttons', function () {
    demoAiWorld();
    $this->app->forgetInstance(AiClient::class);
    $host = DemoLogins::host();
    $cards = collect(ShowcaseCards::for($host))->keyBy('id');

    foreach (['ai_translation', 'model_compare', 'answer_reading'] as $id) {
        expect($cards[$id]['state'])->toBe('link', $id)->and($cards[$id])->not->toHaveKey('note');
    }
    expect($cards['help_chat']['state'])->toBe('action');

    $this->actingAs($host)->get($cards['ai_translation']['href'])->assertOk()->assertSee('Generate AI Translation')->assertSee('model-compare', false);
    $this->actingAs($host)->get($cards['comments']['href'])->assertOk()->assertSee('Categorize Comments');
    $this->actingAs($host)->get($cards['answer_reading']['href'])->assertOk()->assertSee('Read answer sheet');
    $this->actingAs($host)->get('/showcase')->assertOk();
})->group('simulation');

it('returns the canned output of each feature end to end and logs usage', function () {
    demoAiWorld();
    $this->app->forgetInstance(AiClient::class);
    $host = DemoLogins::host();
    $cards = collect(ShowcaseCards::for($host))->keyBy('id');

    $qt = ShowcaseItem::targets('translation')->first();
    $this->actingAs($host)->post(route('AItranslation', $qt->id))->assertOk()
        ->assertSee('sample draft', false)->assertSee('Two points to check');

    $compare = Livewire::actingAs($host)->test(TranslationCompare::class, ['questionTranslationId' => $qt->id])
        ->set('selected', ['openai|gpt-4o-mini', 'anthropic|claude-haiku-4-5'])->call('start')->assertSet('notice', null);
    for ($i = 0; $i < 4 && $compare->get('queue') !== []; $i++) {
        $compare->call('step');
    }
    $columns = collect($compare->get('columns'));
    expect($columns)->toHaveCount(2)->and($columns->every(fn ($c) => $c['status'] === 'done' && str_contains($c['text'], 'sample draft')))->toBeTrue()
        ->and($columns->pluck('text')->unique())->toHaveCount(2);

    Livewire::actingAs($host)->test(HelpChat::class, ['page' => 'dashboard'])
        ->set('message', 'How do I vote on a poll?')->call('ask')->assertSet('notice', null)
        ->assertSee('/voting', false)->assertSee('<a href="/voting"', false);

    $question = ShowcaseItem::target('question');
    $this->actingAs($host)->post(route('comments.categorize', $question->id))->assertRedirect();
    $this->actingAs($host)->get(route('comment.show', $question->id))->assertOk()->assertSee('data-comment-grouping', false)->assertSee('State the data and units explicitly');
    $theme = Comment::where('question_id', $question->id)->first()->content;
    $this->actingAs($host)->get(route('comment.show', $question->id))->assertSee(Str::limit(trim(strip_tags($theme)), 140));

    $submission = ShowcaseItem::targets('reading')->first();
    $this->actingAs($host)->post(route('moderation.readSheet', [$submission->student->delegation_id, $submission->section_id, $submission->id]))
        ->assertRedirect();
    $reading = AnswerReading::latest('id')->firstOrFail();
    $questions = Question::where('section_id', $submission->section_id)->get();
    expect($reading->status)->toBe(AnswerReading::OK);
    foreach ($reading->answers ?? [] as $a) {
        $max = $questions->firstWhere('id', $a['question_id'])?->max_marks;
        expect($a['transcription'])->toContain('Sample transcription');
        if ($max !== null && $a['suggested_mark'] !== null) {
            expect((float) $a['suggested_mark'])->toBeLessThanOrEqual((float) $max);
        }
    }

    foreach (['translation', 'critique', 'comment_grouping', 'help_chat', 'answer_reading'] as $feature) {
        expect(AiUsageLog::where('feature', $feature)->where('success', true)->exists())->toBeTrue($feature);
    }
    expect($cards['ai_admin']['state'])->toBe('link');
    $this->actingAs($host)->get(route('ai.usage'))->assertOk();
})->group('simulation');
