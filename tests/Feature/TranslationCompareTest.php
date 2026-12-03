<?php

use App\Ai\AiResult;
use App\Ai\AiSettings;
use App\Ai\Contracts\AiClient;
use App\Ai\ManagedAiClient;
use App\Ai\ModelAllowlist;
use App\Ai\Testing\FakeAiClient;
use App\Ai\Testing\FakeTransport;
use App\Livewire\TranslationCompare;
use App\Models\AiFeatureModel;
use App\Models\AiUsageLog;
use App\Models\AuditEvent;
use App\Models\Delegation;
use App\Models\QuestionTranslation;
use App\Models\Translation;
use App\Models\User;
use Database\Factories\QuestionFactory;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;

function compareSetup(array $models = ['openai|gpt-4o-mini', 'openai|gpt-4o', 'anthropic|claude-haiku-4-5']): array
{
    config(['ai.features.translation.provider' => 'openai']);
    foreach (['OPENAI_API_KEY' => 'openai', 'ANTHROPIC_API_KEY' => 'anthropic'] as $_ => $p) {
        config(["prism.providers.$p.api_key" => 'k']);
    }
    foreach ($models as $m) {
        [$p, $model] = explode('|', $m);
        AiFeatureModel::create(['feature' => 'translation', 'provider' => $p, 'model' => $model, 'is_default' => $m === $models[0]]);
    }

    $delegation = Delegation::factory()->create();
    $translation = Translation::factory()->create(['delegation_id' => $delegation->id, 'language' => 'French']);
    $question = QuestionFactory::new()->create(['content' => '<p>Original text</p>']);
    $qt = QuestionTranslation::factory()->create(['question_id' => $question->id, 'translation_id' => $translation->id, 'content' => '<p>Mon brouillon</p>']);
    $leader = User::factory()->create(['role_id' => 3, 'team' => $delegation->code]);

    return [$qt, $leader, $delegation];
}

function compareRun($component)
{
    for ($i = 0; $i < 5 && $component->get('queue') !== []; $i++) {
        $component->call('step');
    }

    return $component;
}

beforeEach(fn () => RateLimiter::clear('x'));

test('a translator compares models side by side with time, tokens and cost per column', function () {
    [$qt, $leader] = compareSetup();
    $transport = new FakeTransport([
        new AiResult('<p>Un</p>', 'openai', 'gpt-4o-mini', 2000, 1000),
        new AiResult('<p>Deux</p>', 'openai', 'gpt-4o', 2000, 1000),
    ]);
    $this->app->instance(AiClient::class, new ManagedAiClient(app(AiSettings::class), $transport, app(ModelAllowlist::class)));

    $c = Livewire::actingAs($leader)->test(TranslationCompare::class, ['questionTranslationId' => $qt->id])
        ->set('selected', ['openai|gpt-4o-mini', 'openai|gpt-4o'])
        ->call('start')
        ->assertSet('notice', null)
        ->assertSee('Waiting');
    compareRun($c)->assertSee('Comparison finished')
        ->assertSee('$0.0009')
        ->assertSee('2000 in / 1000 out')->assertSee('$0.0150')
        ->assertSee('Use this one');

    expect(array_column($transport->calls, 'model'))->toBe(['gpt-4o-mini', 'gpt-4o']);
    expect($transport->calls[0]['prompt'])->toContain('French')->toContain('Original text');
    expect(AiUsageLog::where('feature', 'translation')->count())->toBe(2);
    $audit = AuditEvent::where('action', 'ai.compare')->sole();
    expect($audit->after['models'])->toBe(['openai|gpt-4o-mini', 'openai|gpt-4o'])
        ->and(round($audit->after['total_cost'], 4))->toBe(0.0159)
        ->and(json_encode($audit->after))->not->toContain('Un')->not->toContain('Original');
});

test('using an output loads it into the editor and saves nothing', function () {
    [$qt, $leader] = compareSetup();
    $this->app->instance(AiClient::class, new FakeAiClient(['translation' => '<p>Chosen</p>']));

    $c = Livewire::actingAs($leader)->test(TranslationCompare::class, ['questionTranslationId' => $qt->id])
        ->set('selected', ['openai|gpt-4o-mini', 'openai|gpt-4o'])->call('start');
    compareRun($c)->call('use', 1)->assertDispatched('compare-use', text: '<p>Chosen</p>');

    expect($qt->fresh()->content)->toBe('<p>Mon brouillon</p>');
});

test('a tampered model is refused with a friendly message and nothing is called', function () {
    [$qt, $leader] = compareSetup(['openai|gpt-4o-mini', 'openai|gpt-4o']);
    $fake = new FakeAiClient(['translation' => 'x']);
    $this->app->instance(AiClient::class, $fake);

    Livewire::actingAs($leader)->test(TranslationCompare::class, ['questionTranslationId' => $qt->id])
        ->set('selected', ['openai|gpt-4o-mini', 'anthropic|claude-opus-9'])->call('start')
        ->assertSee('not approved for this feature')->assertSet('queue', [])->assertSet('columns', []);

    expect($fake->calls)->toBe([]);
});

test('fewer than two or more than the maximum models are refused', function () {
    [$qt, $leader] = compareSetup();
    $fake = new FakeAiClient(['translation' => 'x']);
    $this->app->instance(AiClient::class, $fake);
    $component = Livewire::actingAs($leader)->test(TranslationCompare::class, ['questionTranslationId' => $qt->id]);

    $component->set('selected', ['openai|gpt-4o'])->call('start')->assertSee('Pick between 2 and 3');
    config(['ai.compare.max_models' => 2]);
    $component->set('selected', ['openai|gpt-4o-mini', 'openai|gpt-4o', 'anthropic|claude-haiku-4-5'])->call('start')->assertSee('Pick between 2 and 2');
    $component->set('selected', ['openai|gpt-4o', 'openai|gpt-4o'])->call('start')->assertSee('Pick between');
    expect($fake->calls)->toBe([]);
});

test('a final translation cannot be compared', function () {
    [$qt, $leader] = compareSetup();
    $fake = new FakeAiClient(['translation' => 'x']);
    $this->app->instance(AiClient::class, $fake);
    $qt->translation->finalise($qt->question->section_id, $leader);

    Livewire::actingAs($leader)->test(TranslationCompare::class, ['questionTranslationId' => $qt->id])
        ->set('selected', ['openai|gpt-4o-mini', 'openai|gpt-4o'])->call('start')->assertSee('is final');
    expect($fake->calls)->toBe([]);
});

test('a translation that turns final mid-comparison stops the remaining models', function () {
    [$qt, $leader] = compareSetup();
    $fake = new FakeAiClient(['translation' => 'x']);
    $this->app->instance(AiClient::class, $fake);

    $c = Livewire::actingAs($leader)->test(TranslationCompare::class, ['questionTranslationId' => $qt->id])
        ->set('selected', ['openai|gpt-4o-mini', 'openai|gpt-4o'])->call('start');
    $qt->translation->finalise($qt->question->section_id, $leader);
    compareRun($c)->assertSee('is final');

    expect($fake->calls)->toBe([]);
});

test('read-only users, strangers and other delegations cannot open or run it', function () {
    [$qt, $leader] = compareSetup();
    $fake = new FakeAiClient(['translation' => 'x']);
    $this->app->instance(AiClient::class, $fake);

    foreach ([User::factory()->readOnly()->create(), User::factory()->create(['role_id' => 3, 'team' => 'Elsewhere'])] as $user) {
        Livewire::actingAs($user)->test(TranslationCompare::class, ['questionTranslationId' => $qt->id])->assertForbidden();
    }
    expect($fake->calls)->toBe([]);
});

test('the per-minute and daily run caps stop a comparison before any call', function () {
    [$qt, $leader] = compareSetup();
    $fake = new FakeAiClient(['translation' => 'x']);
    $this->app->instance(AiClient::class, $fake);
    config(['ai.compare.per_minute' => 1]);
    $pick = ['openai|gpt-4o-mini', 'openai|gpt-4o'];
    $c = Livewire::actingAs($leader)->test(TranslationCompare::class, ['questionTranslationId' => $qt->id]);

    $c->set('selected', $pick)->call('start')->assertSet('notice', null);
    $c->set('selected', $pick)->call('start')->assertSee('too quickly')->assertSet('queue', []);
    expect($fake->calls)->toBe([]);

    RateLimiter::clear('compare:'.$leader->id.':minute');
    config(['ai.compare.per_minute' => 100, 'ai.compare.daily_runs_per_user' => 1]);
    $c->set('selected', $pick)->call('start')->assertSee('1 model comparisons');
});

test('the daily cost caps refuse a comparison and stop one in progress', function () {
    [$qt, $leader] = compareSetup();
    $fake = new FakeAiClient(['translation' => 'x']);
    $this->app->instance(AiClient::class, $fake);
    $pick = ['openai|gpt-4o-mini', 'openai|gpt-4o'];
    AiUsageLog::create(['feature' => 'translation', 'provider' => 'openai', 'model' => 'gpt-4o', 'cost' => 0.60, 'success' => true, 'user_id' => $leader->id]);

    Livewire::actingAs($leader)->test(TranslationCompare::class, ['questionTranslationId' => $qt->id])
        ->set('selected', $pick)->call('start')->assertSee('daily AI translation spending limit')->assertSet('queue', []);

    config(['ai.compare.daily_cost_per_user' => 0, 'ai.compare.daily_cost_cap' => 0.50]);
    Livewire::actingAs($leader)->test(TranslationCompare::class, ['questionTranslationId' => $qt->id])
        ->set('selected', $pick)->call('start')->assertSee('limit for everyone');
    expect($fake->calls)->toBe([]);
});

test('model output is sanitised on the page', function () {
    [$qt, $leader] = compareSetup();
    $this->app->instance(AiClient::class, new FakeAiClient(['translation' => '<script>alert(1)</script><img src=x onerror=alert(2)>']));

    $c = Livewire::actingAs($leader)->test(TranslationCompare::class, ['questionTranslationId' => $qt->id])
        ->set('selected', ['openai|gpt-4o-mini', 'openai|gpt-4o'])->call('start');
    $html = compareRun($c)->html();

    expect($html)->not->toContain('<script>alert(1)')->not->toContain('onerror');
});

test('a failing model shows as failed and the others still finish', function () {
    [$qt, $leader] = compareSetup();
    $transport = new FakeTransport([new RuntimeException('boom'), new RuntimeException('boom'), new AiResult('<p>ok</p>', 'openai', 'gpt-4o', 10, 5)]);
    $this->app->instance(AiClient::class, new ManagedAiClient(app(AiSettings::class), $transport, app(ModelAllowlist::class)));

    $c = Livewire::actingAs($leader)->test(TranslationCompare::class, ['questionTranslationId' => $qt->id])
        ->set('selected', ['anthropic|claude-haiku-4-5', 'openai|gpt-4o'])->call('start');
    compareRun($c)->assertSee(__('ai.failure_service'))->assertDontSee('boom')->assertSee('Use this one');
});

test('the editor offers the comparison only to a translator of a draft with two approved models', function () {
    [$qt, $leader] = compareSetup();
    $this->app->instance(AiClient::class, new FakeAiClient(['translation' => 'x']));

    $this->actingAs($leader)->get(route('question-translation.editor', $qt->id))->assertOk()->assertSee('Compare models');

    $qt->translation->finalise($qt->question->section_id, $leader);
    $this->actingAs($leader)->get(route('question-translation.editor', $qt->id))->assertOk()->assertDontSee('Compare models');
});

test('the accept form sends the version token and that save stores the new text', function () {
    [$qt, $leader] = compareSetup();
    $this->app->instance(AiClient::class, new FakeAiClient(['translation' => '<p>Accepte</p>']));

    $token = $qt->fresh()->versionToken();
    $html = $this->actingAs($leader)->post(route('AItranslation', $qt->id))->assertOk()->getContent();

    expect($html)->toContain('name="base_updated_at" value="'.$token.'"');

    $this->actingAs($leader)->put(route('translations.update', $qt->id), [
        'content' => '<p>Accepte</p>',
        'base_updated_at' => $token,
    ])->assertRedirect(route('question-translation.editor', $qt->id))
        ->assertSessionHas('success');

    expect($qt->fresh()->content)->toBe('<p>Accepte</p>')
        ->and($qt->fresh()->versionToken())->not->toBe($token);
});

test('compare columns render the model html sanitised, not as raw tags', function () {
    [$qt, $leader] = compareSetup();
    $this->app->instance(AiClient::class, new FakeAiClient(['translation' => '<p>Bonjour <strong>monde</strong></p><img src=x onerror=alert(1)>']));

    $c = Livewire::actingAs($leader)->test(TranslationCompare::class, ['questionTranslationId' => $qt->id])
        ->set('selected', ['openai|gpt-4o-mini', 'openai|gpt-4o'])->call('start');
    $html = compareRun($c)->html();

    expect($html)->toContain('<strong>monde</strong>')
        ->not->toContain('&lt;p&gt;Bonjour')
        ->not->toContain('onerror');
});
