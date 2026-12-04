<?php

use App\Ai\AiSettings;
use App\Ai\ProviderModels;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Cache::flush();
    config(['ai.fake_transport' => false]);
    foreach (['openai', 'anthropic', 'gemini', 'groq', 'openrouter', 'mistral'] as $p) {
        config(["prism.providers.$p.api_key" => "secret-$p"]);
    }
    config(['prism.providers.ollama.url' => 'http://ollama.test:11434']);
});

test('each provider response shape is parsed to sorted unique ids', function (string $provider, string $url, array $body, array $expected) {
    Http::fake([$url => Http::response($body)]);

    expect(app(ProviderModels::class)->list($provider))->toBe($expected);
})->with([
    'openai' => ['openai', 'api.openai.com/v1/models', ['data' => [['id' => 'gpt-b'], ['id' => 'gpt-a'], ['id' => 'gpt-a']]], ['gpt-a', 'gpt-b']],
    'anthropic' => ['anthropic', 'api.anthropic.com/v1/models*', ['data' => [['id' => 'claude-z'], ['id' => 'claude-a']]], ['claude-a', 'claude-z']],
    'groq' => ['groq', 'api.groq.com/openai/v1/models', ['data' => [['id' => 'llama-3.1-8b']]], ['llama-3.1-8b']],
    'mistral' => ['mistral', 'api.mistral.ai/v1/models', ['data' => [['id' => 'mistral-small']]], ['mistral-small']],
    'ollama' => ['ollama', 'ollama.test:11434/api/tags', ['models' => [['name' => 'qwen3:8b'], ['name' => 'llama3:latest']]], ['llama3:latest', 'qwen3:8b']],
    'gemini' => ['gemini', 'generativelanguage.googleapis.com/v1beta/models*', ['models' => [
        ['name' => 'models/gemini-2.5-pro', 'supportedGenerationMethods' => ['generateContent']],
        ['name' => 'models/embedding-001', 'supportedGenerationMethods' => ['embedContent']],
        ['name' => 'models/gemini-2.5-flash', 'supportedGenerationMethods' => ['generateContent', 'countTokens']],
    ]], ['gemini-2.5-flash', 'gemini-2.5-pro']],
]);

test('openrouter lists free models first', function () {
    Http::fake(['openrouter.ai/*' => Http::response(['data' => [['id' => 'a/paid'], ['id' => 'z/model:free'], ['id' => 'b/model:free']]])]);

    expect(app(ProviderModels::class)->list('openrouter'))->toBe(['b/model:free', 'z/model:free', 'a/paid']);
});

test('the server key is sent to the provider in the right header', function () {
    Http::fake(['*' => Http::response(['data' => [['id' => 'm']]])]);
    app(ProviderModels::class)->list('anthropic');
    app(ProviderModels::class)->list('openai');

    Http::assertSent(fn ($r) => str_contains($r->url(), 'anthropic') && $r->header('x-api-key') === ['secret-anthropic'] && $r->header('anthropic-version') !== []);
    Http::assertSent(fn ($r) => str_contains($r->url(), 'openai') && $r->header('Authorization') === ['Bearer secret-openai']);
});

test('two lists make one HTTP call', function () {
    Http::fake(['api.openai.com/*' => Http::response(['data' => [['id' => 'gpt-a']]])]);

    app(ProviderModels::class)->list('openai');
    app(ProviderModels::class)->list('openai');

    Http::assertSentCount(1);
});

test('failures, a missing key and an unknown provider give null; a failure is remembered for a minute only', function () {
    Http::fake(['api.openai.com/*' => Http::sequence()->push('nope', 500)->push(['data' => [['id' => 'gpt-a']]]), 'api.groq.com/*' => Http::response(['data' => []])]);
    expect(app(ProviderModels::class)->list('openai'))->toBeNull();
    expect(app(ProviderModels::class)->list('groq'))->toBeNull();

    expect(app(ProviderModels::class)->list('openai'))->toBeNull();
    Http::assertSentCount(2);

    $this->travel(ProviderModels::FAILURE_TTL + 1)->seconds();
    expect(app(ProviderModels::class)->list('openai'))->toBe(['gpt-a']);
    $this->travel(599)->seconds();
    expect(app(ProviderModels::class)->list('openai'))->toBe(['gpt-a']);
    Http::assertSentCount(3);

    config(['prism.providers.mistral.api_key' => '']);
    Http::fake()->preventStrayRequests();
    Http::recorded();
    expect(app(ProviderModels::class)->list('mistral'))->toBeNull();
    expect(app(ProviderModels::class)->list('nope'))->toBeNull();
    Http::assertNothingSent();
});

test('a timeout or connection error gives null', function () {
    Http::fake(['api.openai.com/*' => fn () => throw new ConnectionException('timeout')]);

    expect(app(ProviderModels::class)->list('openai'))->toBeNull();
});

test('ids that fail the model regex are dropped and the list is capped', function () {
    $data = [['id' => 'ok-model'], ['id' => '-bad'], ['id' => 'has space'], ['id' => '<script>'], ['id' => str_repeat('a', 101)]];
    for ($i = 0; $i < 600; $i++) {
        $data[] = ['id' => 'm'.str_pad((string) $i, 4, '0', STR_PAD_LEFT)];
    }
    Http::fake(['api.openai.com/*' => Http::response(['data' => $data])]);

    $list = app(ProviderModels::class)->list('openai');

    expect($list)->toHaveCount(500)->and($list)->not->toContain('-bad', 'has space', '<script>')->and($list[0])->toBe('m0000');
});

test('the fake transport lists the demo models without HTTP', function () {
    config(['ai.fake_transport' => true]);
    Http::fake();

    expect(app(ProviderModels::class)->list('openai'))->toBe(['gpt-4o', 'gpt-4o-mini']);
    expect(app(ProviderModels::class)->list('ollama'))->toBe([]);
    Http::assertNothingSent();
});

test('the models route is host-only, 404s for an unknown provider and never leaks the key', function () {
    Http::fake(['api.openai.com/*' => Http::response(['data' => [['id' => 'gpt-a']]]), 'api.groq.com/*' => Http::response('x', 500)]);
    $host = User::factory()->create(['role_id' => 1]);

    $this->actingAs($host)->getJson(route('ai.settings.models', 'openai'))->assertOk()->assertExactJson(['models' => ['gpt-a']]);
    $this->actingAs($host)->get('/admin/ai/models/nope')->assertNotFound();

    $failed = $this->actingAs($host)->getJson(route('ai.settings.models', 'groq'))->assertOk()->assertJson(['models' => null]);
    expect($failed->json('error'))->toBe(__('ai.models_list_failed'))->and($failed->getContent())->not->toContain('secret-');

    config(['prism.providers.mistral.api_key' => '']);
    $this->actingAs($host)->getJson(route('ai.settings.models', 'mistral'))->assertJson(['models' => null, 'error' => __('ai.models_list_no_key')]);

    foreach ([User::factory()->create(['role_id' => 2]), User::factory()->readOnly()->create()] as $other) {
        $this->actingAs($other)->getJson(route('ai.settings.models', 'openai'))->assertForbidden();
    }
    auth()->logout();
    $this->getJson(route('ai.settings.models', 'openai'))->assertUnauthorized();
});

test('the settings and adapters pages carry the data the model picker needs', function () {
    $host = User::factory()->create(['role_id' => 1]);

    $page = $this->actingAs($host)->get(route('ai.settings'))->assertOk();
    $page->assertSee('data-model-picker', false)->assertSee('data-provider-field="provider"', false)
        ->assertSee('data-provider-field="fallback_provider"', false)->assertSee('/admin/ai/models/__P__', false)
        ->assertSee(__('ai.model_other'), false);
    expect(substr_count($page->getContent(), 'data-model-picker'))->toBe(2 * count(app(AiSettings::class)->features()));

    $this->actingAs($host)->get(route('ai.adapters'))->assertOk()->assertSee('data-model-picker', false);
});

it('leaves out models that cannot chat', function () {
    config(['prism.providers.mistral.api_key' => 'k', 'prism.providers.openrouter.api_key' => 'k']);
    Http::fake([
        '*mistral*' => Http::response(['data' => [['id' => 'mistral-large-latest'], ['id' => 'codestral-embed'], ['id' => 'mistral-ocr-latest'], ['id' => 'mistral-moderation-latest']]]),
        '*openrouter*' => Http::response(['data' => [
            ['id' => 'google/gemma-4-31b-it:free', 'architecture' => ['output_modalities' => ['text']]],
            ['id' => 'google/some-image-model', 'architecture' => ['output_modalities' => ['image']]],
        ]]),
    ]);

    expect(app(ProviderModels::class)->list('mistral'))->toBe(['mistral-large-latest'])
        ->and(app(ProviderModels::class)->list('openrouter'))->toBe(['google/gemma-4-31b-it:free']);
});
