<?php

use App\Ai\AiImage;
use App\Ai\AiSettings;
use App\Ai\Contracts\AiClient;
use App\Ai\Exceptions\AiUnavailable;
use App\Ai\Limits\FeatureLimits;
use App\Ai\ManagedAiClient;
use App\Ai\ModelCatalog;
use App\Ai\Pricing;
use App\Ai\PrismTransport;
use App\Ai\ProviderKeys;
use App\Ai\Testing\FakeAiClient;
use App\Ai\Testing\FakeTransport;
use App\Models\AiFeatureModel;
use App\Models\AiUsageLog;
use App\Models\Delegation;
use App\Models\QuestionTranslation;
use App\Models\Translation;
use App\Models\User;
use Database\Factories\QuestionFactory;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Prism\Prism\Enums\Provider;
use Prism\Prism\Facades\Prism;

beforeEach(function () {
    $this->withoutMiddleware(VerifyCsrfToken::class);
    config(['ai.fake_transport' => false]);
});

test('groq, openrouter and mistral are listed and a key is detected only when set', function () {
    foreach (['groq' => 'Groq', 'openrouter' => 'OpenRouter', 'mistral' => 'Mistral'] as $id => $label) {
        expect(config("ai.providers.$id"))->toBe($label)
            ->and(ProviderKeys::isSet($id))->toBeFalse();
        config(["prism.providers.$id.api_key" => 'k']);
        expect(ProviderKeys::isSet($id))->toBeTrue();
        config(["prism.providers.$id.api_key" => '   ']);
        expect(ProviderKeys::isSet($id))->toBeFalse();
    }

    config(['prism.providers.groq.api_key' => 'k', 'ai.providers' => ['openai' => 'OpenAI']]);
    expect(ProviderKeys::isSet('groq'))->toBeFalse();
});

test('free-tier models are priced at zero and an unknown model stays unpriced', function () {
    expect(config('ai.fallback_price.input'))->toEqual(3.0)
        ->and(config('ai.fallback_price.output'))->toEqual(15.0);

    $catalog = app(ModelCatalog::class);
    $rows = [
        ['groq', 'qwen/qwen3.8-27b', false],
        ['groq', 'openai/gpt-oss-120b', false],
        ['openrouter', 'google/gemma-4-31b-it:free', true],
        ['mistral', 'mistral-small-latest', true],
    ];
    foreach ($rows as [$provider, $model, $vision]) {
        $row = collect($catalog->adapters()[$provider]['models'])->firstWhere('id', $model);
        expect($row)->not->toBeNull()
            ->and($row['note'])->toBe('free tier, rate limited')
            ->and($catalog->isVision($provider, $model))->toBe($vision)
            ->and(Pricing::cost($provider, $model, 1_000_000, 1_000_000))->toBe(0.0);
    }

    expect(Pricing::cost('groq', 'not-a-listed-model', 1_000_000, 1_000_000))->toBeNull()
        ->and(Pricing::cost('openrouter', 'google/gemma-4-31b-it:free', 0, 0))->toBe(0.0);
});

test('a zero cost is counted as zero and a null cost still uses the fallback price', function () {
    $user = User::factory()->create();
    AiUsageLog::create([
        'feature' => 'translation', 'provider' => 'groq', 'model' => 'openai/gpt-oss-120b',
        'input_tokens' => 1_000_000, 'output_tokens' => 1_000_000, 'duration_ms' => 1,
        'cost' => 0, 'success' => true, 'user_id' => $user->id,
    ]);

    expect(FeatureLimits::spentToday('translation', $user))->toEqual(0.0);

    AiUsageLog::create([
        'feature' => 'translation', 'provider' => 'groq', 'model' => 'not-a-listed-model',
        'input_tokens' => 1_000_000, 'output_tokens' => 0, 'duration_ms' => 1,
        'cost' => null, 'success' => true, 'user_id' => $user->id,
    ]);

    expect(FeatureLimits::spentToday('translation', $user))->toEqualWithDelta(3.0, 1e-9);
});

test('the transport asks Prism for each new provider', function (string $provider, string $model, Provider $enum) {
    expect(Provider::from($provider))->toBe($enum);
    $fake = Prism::fake();

    app(PrismTransport::class)->generate($provider, $model, 'system', 'prompt', 0.1, 20);

    $fake->assertRequest(function (array $recorded) use ($provider, $model) {
        expect($recorded)->toHaveCount(1)
            ->and($recorded[0]->provider())->toBe($provider)
            ->and($recorded[0]->model())->toBe($model);
    });
})->with([
    'groq' => ['groq', 'openai/gpt-oss-120b', Provider::Groq],
    'openrouter' => ['openrouter', 'google/gemma-4-31b-it:free', Provider::OpenRouter],
    'mistral' => ['mistral', 'mistral-small-latest', Provider::Mistral],
]);

test('a model of each new provider can be approved and chosen in the picker', function () {
    $host = User::factory()->create(['role_id' => 1]);
    $page = $this->actingAs($host)->get(route('ai.adapters'))->assertOk();
    foreach ([
        'Groq', 'openai/gpt-oss-120b', 'qwen/qwen3.8-27b',
        'OpenRouter', 'google/gemma-4-31b-it:free',
        'Mistral', 'mistral-small-latest', '$0 / $0',
    ] as $text) {
        $page->assertSee($text, false);
    }

    $this->actingAs($host)->put(route('ai.adapters.feature.update', 'translation'), [
        'allowed' => [
            'groq|openai/gpt-oss-120b',
            'openrouter|google/gemma-4-31b-it:free',
            'mistral|mistral-small-latest',
        ],
        'default' => 'groq|openai/gpt-oss-120b',
    ])->assertRedirect(route('ai.adapters'))->assertSessionHasNoErrors();

    expect(AiFeatureModel::where('feature', 'translation')->orderBy('model')->pluck('model')->all())->toBe([
        'google/gemma-4-31b-it:free',
        'mistral-small-latest',
        'openai/gpt-oss-120b',
    ]);

    $delegation = Delegation::factory()->create();
    $translation = Translation::factory()->create(['delegation_id' => $delegation->id, 'language' => 'French']);
    $qt = QuestionTranslation::factory()->create([
        'question_id' => QuestionFactory::new()->create()->id,
        'translation_id' => $translation->id,
    ]);
    $leader = User::factory()->create(['role_id' => 3, 'team' => $delegation->code]);
    config([
        'prism.providers.groq.api_key' => 'gsk-test',
        'prism.providers.openrouter.api_key' => 'or-test',
        'prism.providers.mistral.api_key' => 'ms-test',
    ]);
    $this->app->instance(AiClient::class, new FakeAiClient(['translation' => 'x']));

    $html = $this->actingAs($leader)->get(route('question-translation.editor', $qt->id))->assertOk()->getContent();
    expect($html)->toContain('name="translation_choice"')
        ->toContain('value="groq|openai/gpt-oss-120b"')
        ->toContain('value="openrouter|google/gemma-4-31b-it:free"')
        ->toContain('value="mistral|mistral-small-latest"');
});

test('answer reading refuses a text-only free model and accepts the vision one', function () {
    config([
        'prism.providers.groq.api_key' => 'gsk-test',
        'ai.features.answer_reading.provider' => 'groq',
        'ai.features.answer_reading.model' => 'openai/gpt-oss-120b',
        'ai.features.answer_reading.fallback_provider' => 'none',
        'ai.features.answer_reading.fallback_model' => '',
    ]);
    $client = new ManagedAiClient(app(AiSettings::class), new FakeTransport);

    expect($client->available('answer_reading'))->toBeFalse()
        ->and(fn () => $client->vision('answer_reading', 's', 'p', [AiImage::fromBytes('x', 'image/png')]))->toThrow(AiUnavailable::class);

    config(['prism.providers.openrouter.api_key' => 'or-test', 'ai.features.answer_reading.provider' => 'openrouter', 'ai.features.answer_reading.model' => 'google/gemma-4-31b-it:free']);
    $transport = new FakeTransport;
    $client = new ManagedAiClient(app(AiSettings::class), $transport);

    expect($client->available('answer_reading'))->toBeTrue()
        ->and($client->vision('answer_reading', 's', 'p', [AiImage::fromBytes("\x89PNG", 'image/png')])->model)
        ->toBe('google/gemma-4-31b-it:free')
        ->and($transport->calls[0]['provider'])->toBe('openrouter');

    $host = User::factory()->create(['role_id' => 1]);
    $this->actingAs($host)->put(route('ai.adapters.feature.update', 'answer_reading'), [
        'allowed' => ['groq|openai/gpt-oss-120b'],
    ])->assertSessionHasErrors('allowed');
    $this->actingAs($host)->put(route('ai.adapters.feature.update', 'answer_reading'), [
        'allowed' => ['openrouter|google/gemma-4-31b-it:free', 'mistral|mistral-small-latest'],
    ])->assertSessionHasNoErrors();
    $this->actingAs($host)->put(route('ai.adapters.feature.update', 'translation'), [
        'allowed' => ['groq|openai/gpt-oss-120b'],
    ])->assertSessionHasNoErrors();
});
