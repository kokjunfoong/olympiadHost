<?php

use App\Ai\AiSettings;
use App\Ai\Exceptions\AiFailed;
use App\Ai\ManagedAiClient;
use App\Ai\PrismTransport;
use App\Ai\UserKeys;
use App\Livewire\AiKeys;
use App\Models\AiUsageLog;
use App\Models\User;
use App\Models\UserApiKey;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

const OWN_KEY_HTTP = 'gsk_user-0123456789abcdefQRST';

function ownKeyHttpClient(): ManagedAiClient
{
    config(['ai.features.translation.provider' => 'groq', 'ai.features.translation.model' => 'openai/gpt-oss-120b',
        'ai.features.translation.fallback_provider' => '', 'ai.features.translation.fallback_model' => '',
        'prism.providers.groq.api_key' => 'server-groq-key', 'ai.retries' => 0]);

    return new ManagedAiClient(app(AiSettings::class), new PrismTransport);
}

function ownKeyOkBody(): array
{
    return ['id' => 'x', 'object' => 'chat.completion', 'model' => 'm', 'choices' => [['index' => 0, 'message' => ['role' => 'assistant', 'content' => 'hi'], 'finish_reason' => 'stop']], 'usage' => ['prompt_tokens' => 1, 'completion_tokens' => 1]];
}

it('real Prism path: user key in the Authorization header, then the server key for another user, config untouched', function () {
    Http::fake(['*' => Http::response(ownKeyOkBody(), 200)]);
    $client = ownKeyHttpClient();
    $a = User::factory()->create();
    $b = User::factory()->create();
    app(UserKeys::class)->save($a, 'groq', OWN_KEY_HTTP);

    $this->actingAs($a);
    $client->text('translation', 's', 'p');
    $this->actingAs($b);
    $client->text('translation', 's', 'p');

    $auth = Http::recorded()->map(fn ($pair) => $pair[0]->header('Authorization')[0] ?? null)->all();
    $urls = Http::recorded()->map(fn ($pair) => $pair[0]->url())->all();
    expect($auth)->toBe(['Bearer '.OWN_KEY_HTTP, 'Bearer server-groq-key'])
        ->and(config('prism.providers.groq.api_key'))->toBe('server-groq-key');
});

it('real Prism path: a 401 that echoes the user key leaves the key nowhere in the exception chain or usage log', function () {
    Http::fake(['*' => Http::response(['error' => ['message' => 'Invalid API Key '.OWN_KEY_HTTP]], 401)]);
    $client = ownKeyHttpClient();
    $a = User::factory()->create();
    app(UserKeys::class)->save($a, 'groq', OWN_KEY_HTTP);
    $this->actingAs($a);
    try {
        $client->text('translation', 's', 'p');
    } catch (AiFailed $e) {
        $chain = [];
        for ($x = $e; $x; $x = $x->getPrevious()) {
            $chain[] = get_class($x).': '.$x->getMessage();
        }
        expect(implode("\n", $chain))->not->toContain(OWN_KEY_HTTP)
            ->and($e->category())->toBe('user_key_rejected')
            ->and((string) AiUsageLog::sole()->error)->not->toContain(OWN_KEY_HTTP);

        return;
    }
    $this->fail('AiFailed was not thrown');
});

it('livewire: a key typed but not saved is gone from the snapshot after deleting another key', function () {
    $user = User::factory()->create();
    app(UserKeys::class)->save($user, 'groq', OWN_KEY_HTTP);
    $c = Livewire::actingAs($user)->test(AiKeys::class)->set('apiKey', 'sk-typed-but-not-saved-1234567')->call('delete', 'groq');
    expect(json_encode($c->snapshot))->not->toContain('sk-typed-but-not-saved-1234567');
});

it('user model toArray/json with relations has no key', function () {
    $user = User::factory()->create();
    app(UserKeys::class)->save($user, 'groq', OWN_KEY_HTTP);
    expect(json_encode($user->fresh()->toArray()))->not->toContain(OWN_KEY_HTTP);
    expect(json_encode(UserApiKey::with('user')->get()))->not->toContain(OWN_KEY_HTTP);
});

it('openai: user key drops the host organization/project headers, server key keeps them', function () {
    Http::fake(['*' => Http::response(['error' => ['message' => 'x']], 500)]);
    config(['ai.features.translation.provider' => 'openai', 'ai.features.translation.model' => 'gpt-4o-mini',
        'ai.features.translation.fallback_provider' => '', 'ai.features.translation.fallback_model' => '',
        'prism.providers.openai.api_key' => 'server-openai', 'prism.providers.openai.organization' => 'org-host', 'prism.providers.openai.project' => 'proj-host', 'ai.retries' => 0]);
    $client = new ManagedAiClient(app(AiSettings::class), new PrismTransport);
    $a = User::factory()->create();
    $b = User::factory()->create();
    app(UserKeys::class)->save($a, 'openai', OWN_KEY_HTTP);
    foreach ([$a, $b] as $u) {
        $this->actingAs($u);
        try {
            $client->text('translation', 's', 'p');
        } catch (AiFailed) {
        }
    }
    $h = Http::recorded()->map(fn ($p) => [$p[0]->header('Authorization')[0] ?? null, $p[0]->header('OpenAI-Organization')[0] ?? null, $p[0]->header('OpenAI-Project')[0] ?? null])->all();
    expect($h[0])->toBe(['Bearer '.OWN_KEY_HTTP, null, null])->and($h[1])->toBe(['Bearer server-openai', 'org-host', 'proj-host']);
});
