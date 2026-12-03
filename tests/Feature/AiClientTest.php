<?php

use App\Ai\AiResult;
use App\Ai\AiSettings;
use App\Ai\Contracts\AiClient;
use App\Ai\Contracts\AiTransport;
use App\Ai\ErrorSummary;
use App\Ai\Exceptions\AiFailed;
use App\Ai\Exceptions\AiUnavailable;
use App\Ai\Testing\FakeAiClient;
use App\Ai\Testing\FakeTransport;
use App\Models\AiFeatureSetting;
use App\Models\AiUsageLog;
use App\Models\Comment;
use App\Models\Delegation;
use App\Models\QuestionTranslation;
use App\Models\Translation;
use App\Models\User;
use Database\Factories\QuestionFactory;

function aiConfigured(array $feature = []): void
{
    config([
        'prism.providers.openai.api_key' => 'sk-test',
        'prism.providers.anthropic.api_key' => 'sk-ant-test',
        'ai.features.translation' => array_merge(config('ai.features.translation'), [
            'provider' => 'openai', 'model' => 'gpt-4o-mini', 'temperature' => 0.2, 'max_tokens' => 500,
            'fallback_provider' => 'none', 'fallback_model' => '',
        ], $feature),
    ]);
}

function aiClientWith(FakeTransport $transport): AiClient
{
    app()->instance(AiTransport::class, $transport);

    return app(AiClient::class);
}

test('config defaults apply until a DB override exists, then the override wins', function () {
    aiConfigured();
    $settings = app(AiSettings::class);

    $default = $settings->for('translation');
    expect([$default->provider, $default->model, $default->temperature, $default->maxTokens, $default->overridden])
        ->toBe(['openai', 'gpt-4o-mini', 0.2, 500, false]);

    AiFeatureSetting::create([
        'feature' => 'translation', 'provider' => 'anthropic', 'model' => 'claude-haiku-4-5',
        'temperature' => 0.7, 'max_tokens' => 900, 'fallback_provider' => 'openai', 'fallback_model' => 'gpt-4o',
    ]);

    $override = $settings->for('translation');
    expect([$override->provider, $override->model, $override->temperature, $override->maxTokens, $override->fallbackProvider, $override->fallbackModel, $override->overridden])
        ->toBe(['anthropic', 'claude-haiku-4-5', 0.7, 900, 'openai', 'gpt-4o', true]);

    expect($settings->for('critique')->overridden)->toBeFalse();
    expect(fn () => $settings->for('nonsense'))->toThrow(InvalidArgumentException::class);
});

test('the override settings reach the transport', function () {
    aiConfigured();
    AiFeatureSetting::create([
        'feature' => 'translation', 'provider' => 'anthropic', 'model' => 'claude-haiku-4-5',
        'temperature' => 0.7, 'max_tokens' => 900, 'fallback_provider' => 'none', 'fallback_model' => '',
    ]);
    $transport = new FakeTransport;

    aiClientWith($transport)->text('translation', 'sys', 'hello');

    expect($transport->calls)->toHaveCount(1);
    expect($transport->calls[0])->toMatchArray([
        'provider' => 'anthropic', 'model' => 'claude-haiku-4-5', 'system' => 'sys', 'prompt' => 'hello',
        'temperature' => 0.7, 'maxTokens' => 900,
    ]);
});

test('a successful call logs one usage row with tokens, duration and estimated cost', function () {
    aiConfigured();
    $user = User::factory()->create();
    $transport = new FakeTransport([new AiResult('bonjour', 'openai', 'gpt-4o-mini', 1000, 2000)]);

    $this->actingAs($user);
    $result = aiClientWith($transport)->text('translation', 's', 'p');

    expect($result->text)->toBe('bonjour');
    $log = AiUsageLog::sole();
    expect($log->feature)->toBe('translation')
        ->and($log->provider)->toBe('openai')->and($log->model)->toBe('gpt-4o-mini')
        ->and($log->input_tokens)->toBe(1000)->and($log->output_tokens)->toBe(2000)
        ->and($log->success)->toBeTrue()->and($log->is_fallback)->toBeFalse()
        ->and($log->user_id)->toBe($user->id)
        ->and($log->cost)->toBe(0.00135);
});

test('a primary failure falls back once and both attempts are logged', function () {
    aiConfigured(['fallback_provider' => 'anthropic', 'fallback_model' => 'claude-haiku-4-5']);
    $transport = new FakeTransport([
        new RuntimeException('boom from openai'),
        new AiResult('salut', 'anthropic', 'claude-haiku-4-5', 10, 20),
    ]);

    $result = aiClientWith($transport)->text('translation', 's', 'p');

    expect($result->provider)->toBe('anthropic');
    expect(array_column($transport->calls, 'provider'))->toBe(['openai', 'anthropic']);
    $logs = AiUsageLog::orderBy('id')->get();
    expect($logs->pluck('success')->all())->toBe([false, true]);
    expect($logs->pluck('is_fallback')->all())->toBe([false, true]);
    expect($logs[0]->error)->toBe('error - RuntimeException')->not->toContain('boom');
    expect($logs[0]->cost)->toBeNull();
});

test('a primary success never touches the fallback', function () {
    aiConfigured(['fallback_provider' => 'anthropic', 'fallback_model' => 'claude-haiku-4-5']);
    $transport = new FakeTransport;

    aiClientWith($transport)->text('translation', 's', 'p');

    expect($transport->calls)->toHaveCount(1);
    expect(AiUsageLog::count())->toBe(1);
});

test('when primary and fallback both fail the call throws AiFailed and logs both failures', function () {
    aiConfigured(['fallback_provider' => 'anthropic', 'fallback_model' => 'claude-haiku-4-5']);
    $transport = new FakeTransport([new RuntimeException('one'), new RuntimeException('two')]);

    expect(fn () => aiClientWith($transport)->text('translation', 's', 'p'))->toThrow(AiFailed::class);

    expect(AiUsageLog::where('success', false)->count())->toBe(2);
    expect($transport->calls)->toHaveCount(2);
});

test('a missing key or provider none makes the feature unavailable without any call or log', function (string $provider, ?string $key) {
    aiConfigured(['provider' => $provider]);
    config(['prism.providers.openai.api_key' => $key ?? '']);
    $transport = new FakeTransport;
    $client = aiClientWith($transport);

    expect($client->available('translation'))->toBeFalse();
    expect(fn () => $client->text('translation', 's', 'p'))->toThrow(AiUnavailable::class);
    expect($transport->calls)->toBe([]);
    expect(AiUsageLog::count())->toBe(0);
})->with([['openai', ''], ['openai', null], ['none', 'sk-test']]);

test('an unusable primary is skipped and a usable fallback serves the call', function () {
    aiConfigured(['fallback_provider' => 'anthropic', 'fallback_model' => 'claude-haiku-4-5']);
    config(['prism.providers.openai.api_key' => '']);
    $transport = new FakeTransport;

    $result = aiClientWith($transport)->text('translation', 's', 'p');

    expect($result->provider)->toBe('anthropic');
    expect($transport->calls)->toHaveCount(1);
});

test('the translation page hides the AI button and its route returns a clean error when disabled', function () {
    $delegation = Delegation::factory()->create(['name' => 'Gaul']);
    $translation = Translation::factory()->create(['delegation_id' => $delegation->id, 'language' => 'French']);
    $question = QuestionFactory::new()->create();
    $qt = QuestionTranslation::factory()->create(['question_id' => $question->id, 'translation_id' => $translation->id]);
    $leader = User::factory()->create(['role_id' => 3, 'team' => 'gaul']);

    $this->actingAs($leader)->get(route('question-translation.editor', $qt->id))
        ->assertOk()->assertDontSee('Generate AI Translation');

    $this->actingAs($leader)->post(route('AItranslation', $qt->id))
        ->assertRedirect(route('question-translation.editor', $qt->id))
        ->assertSessionHas('error');

    $this->app->instance(AiClient::class, new FakeAiClient(['translation' => 'x']));
    $this->actingAs($leader)->get(route('question-translation.editor', $qt->id))
        ->assertOk()->assertSee('Generate AI Translation');
});

test('a failing provider gives a clean redirect, not a 500', function () {
    $delegation = Delegation::factory()->create(['name' => 'Gaul']);
    $translation = Translation::factory()->create(['delegation_id' => $delegation->id, 'language' => 'French']);
    $qt = QuestionTranslation::factory()->create(['question_id' => QuestionFactory::new()->create()->id, 'translation_id' => $translation->id]);
    $this->app->instance(AiClient::class, new FakeAiClient(['translation' => new RuntimeException('down')]));

    $this->actingAs(User::factory()->create(['role_id' => 3, 'team' => 'gaul']))
        ->post(route('AItranslation', $qt->id))->assertRedirect()->assertSessionHas('error');
});

test('a failed critique still shows the translation', function () {
    $delegation = Delegation::factory()->create(['name' => 'Gaul']);
    $translation = Translation::factory()->create(['delegation_id' => $delegation->id, 'language' => 'French']);
    $qt = QuestionTranslation::factory()->create(['question_id' => QuestionFactory::new()->create()->id, 'translation_id' => $translation->id]);
    $this->app->instance(AiClient::class, new FakeAiClient(['translation' => 'Nouveau texte', 'critique' => new RuntimeException('down')]));

    $this->actingAs(User::factory()->create(['role_id' => 3, 'team' => 'gaul']))
        ->post(route('AItranslation', $qt->id))->assertOk()->assertSee('Nouveau texte')
        ->assertSee(__('ai.failure_service'))->assertSee(__('translation.critique_still_usable'));
});

test('the comment page hides the categorize button and the route errors cleanly when disabled', function () {
    $question = QuestionFactory::new()->create();
    $admin = User::factory()->create(['role_id' => 2]);
    Comment::create(['content' => 'remark', 'user_id' => $admin->id, 'question_id' => $question->id]);

    $this->actingAs($admin)->get(route('comment.show', $question->id))->assertOk()->assertDontSee('Categorize Comments');
    $this->actingAs($admin)->post(route('comments.categorize', $question->id))
        ->assertRedirect(route('comment.show', $question->id))->assertSessionHas('error');

    $this->app->instance(AiClient::class, new FakeAiClient(['comment_grouping' => 'x']));
    $this->actingAs($admin)->get(route('comment.show', $question->id))->assertSee('Categorize Comments');
});

test('the usage log keeps a short error category, never the provider message or a key', function () {
    aiConfigured();
    $transport = new FakeTransport([
        new RuntimeException('Incorrect API key provided: sk-proj-abcd****wxyz. You can find your key at https://platform.openai.com'),
    ]);

    expect(fn () => aiClientWith($transport)->text('translation', 's', 'p'))->toThrow(AiFailed::class);

    $error = AiUsageLog::firstOrFail()->error;
    expect($error)->toBe('error - RuntimeException');
    expect($error)->not->toContain('sk-')->not->toContain('API key')->not->toContain('****');
});

test('the error summary names the category and HTTP status without the message', function () {
    $secret = 'sk-live-1234567890abcdefghijkl';
    $make = fn (int $status) => new Exception("HTTP $status with $secret", $status);

    expect(ErrorSummary::of($make(401)))->toBe('auth (HTTP 401) - Exception');
    expect(ErrorSummary::of($make(429)))->toBe('rate_limited (HTTP 429) - Exception');
    expect(ErrorSummary::of($make(503)))->toBe('provider_error (HTTP 503) - Exception');
    expect(ErrorSummary::of(new Exception("cURL error 28: Operation timed out $secret")))->toBe('timeout - Exception');
    foreach ([401, 429, 503] as $code) {
        expect(ErrorSummary::of($make($code)))->not->toContain($secret);
    }
});

test('the error summary reads a bracketed status from a provider message without keeping the message', function () {
    $e = new Exception('OpenAI Error [401]: Incorrect API key provided: sk-abc123****xyz');

    expect(ErrorSummary::of($e))->toBe('auth (HTTP 401) - Exception');
});
