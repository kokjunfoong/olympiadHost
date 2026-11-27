<?php

use App\Models\AiFeatureSetting;
use App\Models\AiUsageLog;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;

beforeEach(function () {
    $this->withoutMiddleware(VerifyCsrfToken::class);
    $this->host = User::factory()->create(['role_id' => 1]);
});

function validAiInput(array $over = []): array
{
    return array_merge([
        'provider' => 'openai', 'model' => 'gpt-4o-mini', 'temperature' => 0.4, 'max_tokens' => 800,
        'fallback_provider' => 'anthropic', 'fallback_model' => 'claude-haiku-4-5',
    ], $over);
}

test('the AI pages are host-only', function () {
    $readOnly = User::factory()->readOnly()->create();
    foreach ([['get', route('ai.settings')], ['get', route('ai.usage')],
        ['put', route('ai.settings.update', 'translation')], ['delete', route('ai.settings.reset', 'translation')]] as [$method, $url]) {
        $this->actingAs($this->host)->call($method, $url)->assertStatus($method === 'get' ? 200 : 302);
        foreach ([User::factory()->create(['role_id' => 2]), User::factory()->create(['role_id' => 3, 'team' => 'x']), $readOnly] as $other) {
            $this->actingAs($other)->call($method, $url)->assertForbidden();
        }
    }
    auth()->logout();
    $this->get(route('ai.settings'))->assertRedirect();
});

test('the settings page shows key status but never a key', function () {
    config(['prism.providers.openai.api_key' => 'sk-secret-value', 'prism.providers.anthropic.api_key' => '']);

    $this->actingAs($this->host)->get(route('ai.settings'))
        ->assertOk()->assertSee('OpenAI: ', false)->assertSee('key set')->assertSee('key missing')
        ->assertDontSee('sk-secret-value');
});

test('saving stores an override and the page reflects it; reset removes it', function () {
    $this->actingAs($this->host)->put(route('ai.settings.update', 'translation'), validAiInput())
        ->assertRedirect(route('ai.settings'))->assertSessionHas('success');

    expect(AiFeatureSetting::where('feature', 'translation')->sole())
        ->provider->toBe('openai')->max_tokens->toBe(800)->fallback_model->toBe('claude-haiku-4-5');

    $this->actingAs($this->host)->put(route('ai.settings.update', 'translation'), validAiInput(['model' => 'gpt-4o']));
    expect(AiFeatureSetting::count())->toBe(1);
    expect(AiFeatureSetting::first()->model)->toBe('gpt-4o');

    $this->actingAs($this->host)->get(route('ai.settings'))->assertSee('saved override');
    $this->actingAs($this->host)->delete(route('ai.settings.reset', 'translation'))->assertRedirect(route('ai.settings'));
    expect(AiFeatureSetting::count())->toBe(0);
});

test('bad provider, model, temperature, tokens or fallback input is rejected and nothing is saved', function (array $over, string $field) {
    $this->actingAs($this->host)->put(route('ai.settings.update', 'translation'), validAiInput($over))
        ->assertSessionHasErrors($field);

    expect(AiFeatureSetting::count())->toBe(0);
})->with([
    'unknown provider' => [['provider' => 'skynet'], 'provider'],
    'fake is not selectable' => [['provider' => 'fake'], 'provider'],
    'empty model' => [['model' => ''], 'model'],
    'model with spaces and shell characters' => [['model' => 'gpt; rm -rf /'], 'model'],
    'model too long' => [['model' => str_repeat('a', 101)], 'model'],
    'temperature too high' => [['temperature' => 5], 'temperature'],
    'negative temperature' => [['temperature' => -1], 'temperature'],
    'zero tokens' => [['max_tokens' => 0], 'max_tokens'],
    'huge tokens' => [['max_tokens' => 10_000_000], 'max_tokens'],
    'unknown fallback provider' => [['fallback_provider' => 'skynet'], 'fallback_provider'],
    'fallback provider without model' => [['fallback_model' => ''], 'fallback_model'],
]);

test('an API key field in the request is ignored and never stored', function () {
    $this->actingAs($this->host)->put(route('ai.settings.update', 'translation'), validAiInput(['api_key' => 'sk-leak']));

    expect(json_encode(AiFeatureSetting::first()->toArray()))->not->toContain('sk-leak');
});

test('provider none is accepted and clears the fallback model', function () {
    $this->actingAs($this->host)->put(route('ai.settings.update', 'critique'), validAiInput([
        'provider' => 'none', 'fallback_provider' => 'none', 'fallback_model' => 'leftover',
    ]))->assertSessionHasNoErrors();

    $row = AiFeatureSetting::where('feature', 'critique')->sole();
    expect($row->provider)->toBe('none')->and($row->fallback_model)->toBe('');
});

test('an unknown feature is a 404', function () {
    $this->actingAs($this->host)->put(route('ai.settings.update', 'mining'), validAiInput())->assertNotFound();
    $this->actingAs($this->host)->delete(route('ai.settings.reset', 'mining'))->assertNotFound();
});

test('the usage page lists calls with totals', function () {
    foreach ([[true, 100, 50, 0.001], [true, 300, 150, 0.003], [false, 0, 0, null]] as [$ok, $in, $out, $cost]) {
        AiUsageLog::create([
            'feature' => 'translation', 'provider' => 'openai', 'model' => 'gpt-4o-mini', 'input_tokens' => $in,
            'output_tokens' => $out, 'duration_ms' => 120, 'cost' => $cost, 'success' => $ok,
            'error' => $ok ? null : 'RuntimeException: timeout',
        ]);
    }

    $this->actingAs($this->host)->get(route('ai.usage'))
        ->assertOk()->assertSee('translation')->assertSee('RuntimeException: timeout')
        ->assertSeeInOrder(['Total', '3', '1', '400', '200', '0.0040']);
});
