<?php

use App\Ai\AiResult;
use App\Ai\Contracts\AiClient;
use App\Ai\Contracts\AiTransport;
use App\Ai\ModelChoice;
use App\Ai\Testing\FakeAiClient;
use App\Ai\Testing\FakeTransport;
use App\Models\AiCustomModel;
use App\Models\AiFeatureModel;
use App\Models\AiUsageLog;
use App\Models\Comment;
use App\Models\Delegation;
use App\Models\QuestionTranslation;
use App\Models\Translation;
use App\Models\User;
use Database\Factories\QuestionFactory;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;

beforeEach(function () {
    $this->withoutMiddleware(VerifyCsrfToken::class);
    config([
        'prism.providers.openai.api_key' => 'sk-test',
        'prism.providers.anthropic.api_key' => 'sk-ant-test',
        'ai.features.translation' => array_merge(config('ai.features.translation'), [
            'provider' => 'openai', 'model' => 'gpt-4o-mini', 'fallback_provider' => 'none', 'fallback_model' => '',
        ]),
    ]);
});

function allow(string $feature, string $provider, string $model, bool $default = false): void
{
    AiFeatureModel::create(compact('feature', 'provider', 'model') + ['is_default' => $default]);
}

function translatorFixture(): array
{
    $delegation = Delegation::factory()->create(['name' => 'Gaul']);
    $translation = Translation::factory()->create(['delegation_id' => $delegation->id, 'language' => 'French']);
    $qt = QuestionTranslation::factory()->create([
        'question_id' => QuestionFactory::new()->create()->id, 'translation_id' => $translation->id,
    ]);

    return [$qt, User::factory()->create(['role_id' => 3, 'team' => 'gaul'])];
}

test('a pick on the allowlist reaches the transport first and is logged as user chosen', function () {
    allow('translation', 'openai', 'gpt-4o-mini', true);
    allow('translation', 'anthropic', 'claude-haiku-4-5');
    [$qt, $user] = translatorFixture();
    $transport = new FakeTransport;
    app()->instance(AiTransport::class, $transport);

    $this->actingAs($user)->post(route('AItranslation', ['questionTranslationId' => $qt->id, 'translation_choice' => 'anthropic|claude-haiku-4-5']))->assertOk();

    expect($transport->calls[0]['provider'])->toBe('anthropic')->and($transport->calls[0]['model'])->toBe('claude-haiku-4-5');
    expect(AiUsageLog::where('feature', 'translation')->first()->chosen_by_user)->toBeTrue();
});

test('a tampered provider or model is bounced back with a notice and never reaches the transport', function (string $choice) {
    allow('translation', 'openai', 'gpt-4o-mini');
    [$qt, $user] = translatorFixture();
    $transport = new FakeTransport;
    app()->instance(AiTransport::class, $transport);

    $this->actingAs($user)->post(route('AItranslation', ['questionTranslationId' => $qt->id, 'translation_choice' => $choice]))
        ->assertRedirect(route('question-translation.editor', ['questionTranslation' => $qt->id]))
        ->assertSessionHas('error', 'That model is not approved for this feature. Please pick one from the list.');

    expect($transport->calls)->toBe([]);
})->with(['openai|gpt-4o', 'anthropic|claude-haiku-4-5', 'nonsense', '|', 'openai|gpt-4o-mini|x']);

test('an array-valued pick is bounced back with a notice', function () {
    allow('translation', 'openai', 'gpt-4o-mini');
    [$qt, $user] = translatorFixture();

    $this->actingAs($user)->post(route('AItranslation', ['questionTranslationId' => $qt->id]).'?translation_choice[]=openai|gpt-4o-mini')->assertRedirect()->assertSessionHas('error');
});

test('without a pick the marked default is used and not flagged as user chosen', function () {
    allow('translation', 'openai', 'gpt-4o-mini');
    allow('translation', 'anthropic', 'claude-haiku-4-5', true);
    [$qt, $user] = translatorFixture();
    $transport = new FakeTransport;
    app()->instance(AiTransport::class, $transport);

    $this->actingAs($user)->post(route('AItranslation', $qt->id))->assertOk();

    expect($transport->calls[0]['model'])->toBe('claude-haiku-4-5');
    expect(AiUsageLog::where('feature', 'translation')->first()->chosen_by_user)->toBeFalse();
});

test('an empty allowlist keeps the feature settings and ignores a submitted pick', function () {
    [$qt, $user] = translatorFixture();
    $transport = new FakeTransport;
    app()->instance(AiTransport::class, $transport);

    $this->actingAs($user)->post(route('AItranslation', ['questionTranslationId' => $qt->id, 'translation_choice' => 'anthropic|claude-haiku-4-5']))->assertOk();

    expect($transport->calls[0]['model'])->toBe('gpt-4o-mini');
    expect(AiUsageLog::first()->chosen_by_user)->toBeFalse();
});

test('the feature settings are the fallback after the chosen model fails', function () {
    allow('translation', 'anthropic', 'claude-haiku-4-5');
    $transport = new FakeTransport([new RuntimeException('boom')]);
    app()->instance(AiTransport::class, $transport);

    $result = app(AiClient::class)->text('translation', 's', 'p', new ModelChoice('anthropic', 'claude-haiku-4-5'));

    expect($transport->calls)->toHaveCount(2)
        ->and($transport->calls[1]['provider'])->toBe('openai')
        ->and($result->model)->toBe('gpt-4o-mini');
    $logs = AiUsageLog::orderBy('id')->get();
    expect([$logs[0]->success, $logs[0]->chosen_by_user, $logs[1]->is_fallback, $logs[1]->chosen_by_user])->toBe([false, true, true, false]);
});

test('a feature with no settings provider is still available through its allowlist', function () {
    config(['ai.features.critique.provider' => 'none']);
    expect(app(AiClient::class)->available('critique'))->toBeFalse();

    allow('critique', 'openai', 'gpt-4o-mini');
    expect(app(AiClient::class)->available('critique'))->toBeTrue();
});

test('the picker is a select for several models, hidden for one, absent for none', function () {
    [$qt, $user] = translatorFixture();
    $this->app->instance(AiClient::class, new FakeAiClient(['translation' => 'x']));
    $editor = fn () => $this->actingAs($user)->get(route('question-translation.editor', $qt->id));

    $editor()->assertOk()->assertDontSee('name="translation_choice"', false);

    allow('translation', 'openai', 'gpt-4o-mini');
    $editor()->assertSee('<input type="hidden" name="translation_choice" value="openai|gpt-4o-mini">', false)
        ->assertDontSee('<select name="translation_choice"', false);

    allow('translation', 'anthropic', 'claude-haiku-4-5', true);
    $editor()->assertSee('<select name="translation_choice"', false)
        ->assertSeeInOrder(['value="anthropic|claude-haiku-4-5" selected', 'value="openai|gpt-4o-mini"'], false);
});

test('the pick is handed to the client for the comment grouping too', function () {
    allow('comment_grouping', 'openai', 'gpt-4o-mini');
    $fake = new FakeAiClient(['comment_grouping' => 'summary']);
    $this->app->instance(AiClient::class, $fake);
    $question = QuestionFactory::new()->create();
    $host = User::factory()->create(['role_id' => 1]);
    Comment::create(['content' => 'remark', 'user_id' => $host->id, 'question_id' => $question->id]);

    $this->actingAs($host)->post(route('comments.categorize', ['question_id' => $question->id, 'choice' => 'openai|gpt-4o-mini']))->assertRedirect(route('comment.show', ['question' => $question->id]))->assertSessionMissing('error');
    expect($fake->calls[0]['choice']->key())->toBe('openai|gpt-4o-mini');

    $this->actingAs($host)->post(route('comments.categorize', ['question_id' => $question->id, 'choice' => 'openai|gpt-4o']))
        ->assertRedirect(route('comment.show', ['question' => $question->id]))->assertSessionHas('error');
    expect($fake->calls)->toHaveCount(1);
});

test('a read-only user cannot trigger either AI action', function () {
    $fake = new FakeAiClient(['translation' => 'x', 'critique' => 'y', 'comment_grouping' => 'z']);
    $this->app->instance(AiClient::class, $fake);
    [$qt] = translatorFixture();
    $readOnly = User::factory()->readOnly()->create();

    $this->actingAs($readOnly)->post(route('AItranslation', $qt->id))->assertForbidden();
    $this->actingAs($readOnly)->post(route('comments.categorize', ['question_id' => 1]))->assertForbidden();
    expect($fake->calls)->toBe([]);
});

test('the adapter admin page is host-only and saving enforces the catalog', function () {
    $host = User::factory()->create(['role_id' => 1]);
    $readOnly = User::factory()->readOnly()->create();

    $this->actingAs($host)->get(route('ai.adapters'))->assertOk()->assertSee('GPT-4o mini');
    $this->actingAs($readOnly)->get(route('ai.adapters'))->assertForbidden();
    $this->actingAs($readOnly)->put(route('ai.adapters.feature.update', 'translation'), ['allowed' => ['openai|gpt-4o']])->assertForbidden();

    $url = route('ai.adapters.feature.update', 'translation');
    $this->actingAs($host)->put($url, ['allowed' => ['openai|gpt-4o', 'openai|gpt-4o-mini'], 'default' => 'openai|gpt-4o'])->assertRedirect(route('ai.adapters'));
    expect(AiFeatureModel::where('feature', 'translation')->count())->toBe(2)
        ->and(AiFeatureModel::where('is_default', true)->value('model'))->toBe('gpt-4o');

    $this->actingAs($host)->put($url, ['allowed' => ['openai|made-up']])->assertSessionHasErrors('allowed');
    $this->actingAs($host)->put($url, ['allowed' => ['openai|gpt-4o'], 'default' => 'openai|gpt-4o-mini'])->assertSessionHasErrors('default');
    expect(AiFeatureModel::where('feature', 'translation')->count())->toBe(2);

    $this->actingAs($host)->put(route('ai.adapters.feature.update', 'nope'), [])->assertNotFound();
    $this->actingAs($host)->put($url, [])->assertRedirect();
    expect(AiFeatureModel::count())->toBe(0);
});

test('the host can add a model with a price, use it and remove it', function () {
    $host = User::factory()->create(['role_id' => 1]);
    config(['prism.providers.ollama.url' => 'http://localhost:11434']);

    $this->actingAs($host)->post(route('ai.adapters.models.store'), ['provider' => 'ollama', 'model' => 'llama3.2:3b', 'input_price' => 0.1, 'output_price' => 0.2])
        ->assertRedirect(route('ai.adapters'));
    $this->actingAs($host)->put(route('ai.adapters.feature.update', 'translation'), ['allowed' => ['ollama|llama3.2:3b']])->assertRedirect();

    $transport = new FakeTransport([new AiResult('t', 'ollama', 'llama3.2:3b', 1_000_000, 0)]);
    app()->instance(AiTransport::class, $transport);
    app(AiClient::class)->text('translation', 's', 'p', new ModelChoice('ollama', 'llama3.2:3b'));
    expect(AiUsageLog::first()->cost)->toBe(0.1);

    foreach ([['provider' => 'openai', 'model' => '../etc'], ['provider' => 'nope', 'model' => 'x'], ['provider' => 'openai', 'model' => 'gpt-4o'],
        ['provider' => 'openai', 'model' => 'new-one', 'input_price' => 1]] as $bad) {
        $this->actingAs($host)->post(route('ai.adapters.models.store'), $bad)->assertSessionHasErrors();
    }

    $this->actingAs($host)->delete(route('ai.adapters.models.destroy', AiCustomModel::first()->id))->assertRedirect();
    expect(AiCustomModel::count())->toBe(0)->and(AiFeatureModel::count())->toBe(0);
});

test('the model list is visible to view users and closed to users without a grant', function () {
    allow('translation', 'openai', 'gpt-4o-mini', true);
    $this->actingAs(User::factory()->readOnly()->create())->get(route('ai.models'))->assertOk()->assertSee('GPT-4o mini')->assertSee('default');
    $this->actingAs(User::factory()->withoutRole()->create())->get(route('ai.models'))->assertForbidden();
    auth()->logout();
    $this->get(route('ai.models'))->assertRedirect();
});

test('the usage page can filter to user-picked calls', function () {
    $host = User::factory()->create(['role_id' => 1]);
    AiUsageLog::create(['feature' => 'translation', 'provider' => 'openai', 'model' => 'picked-model', 'success' => true, 'chosen_by_user' => true]);
    AiUsageLog::create(['feature' => 'translation', 'provider' => 'openai', 'model' => 'default-model', 'success' => true]);

    $this->actingAs($host)->get(route('ai.usage'))->assertSee('default-model')->assertSee('picked-model');
    $this->actingAs($host)->get(route('ai.usage', ['chosen' => 1]))->assertSee('picked-model')->assertDontSee('default-model');
});
