<?php

use App\Ai\AiSettings;
use App\Ai\AnswerReading\ReadingLimits;
use App\Ai\Compare\CompareLimits;
use App\Ai\Contracts\AiTransport;
use App\Ai\Exceptions\AiFailed;
use App\Ai\FailureMessage;
use App\Ai\HelpChat\HelpChatLimits;
use App\Ai\Limits\FeatureLimits;
use App\Ai\ManagedAiClient;
use App\Ai\ModelChoice;
use App\Ai\Testing\FakeTransport;
use App\Ai\UserKeys;
use App\Livewire\AiKeys;
use App\Models\AiUsageLog;
use App\Models\AuditEvent;
use App\Models\User;
use App\Models\UserApiKey;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

const OWN_KEY = 'sk-own-0123456789abcdefWXYZ';

function logCalls(User $user, string $feature, int $n, array $extra = []): void
{
    for ($i = 0; $i < $n; $i++) {
        AiUsageLog::create($extra + ['feature' => $feature, 'provider' => 'groq', 'model' => 'm', 'input_tokens' => 1, 'output_tokens' => 1,
            'duration_ms' => 1, 'cost' => 0, 'success' => true, 'user_id' => $user->id]);
    }
}

/** The real client on a scripted transport; translation's primary is openai, which has no server key. */
function ownKeyClient(array $script = []): array
{
    config(['ai.features.translation.provider' => 'openai', 'ai.features.translation.model' => 'gpt-4o-mini',
        'ai.features.translation.fallback_provider' => 'groq', 'ai.features.translation.fallback_model' => 'openai/gpt-oss-120b',
        'prism.providers.openai.api_key' => '', 'prism.providers.groq.api_key' => 'server-groq-key']);
    $transport = new FakeTransport($script);
    app()->instance(AiTransport::class, $transport);

    return [new ManagedAiClient(app(AiSettings::class), $transport), $transport];
}

it('refuses the N+1th server-key request of the day for every capped feature, counting only that user\'s first attempts', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    config(['ai.limits.translation.daily_calls_per_user' => 3, 'ai.limits.critique.daily_calls_per_user' => 2,
        'ai.limits.comment_grouping.daily_calls_per_user' => 1, 'ai.help_chat.daily_calls_per_user' => 2,
        'ai.answer_reading.daily_per_user' => 2, 'ai.limits.translation.per_minute' => 100, 'ai.limits.critique.per_minute' => 100,
        'ai.limits.comment_grouping.per_minute' => 100, 'ai.help_chat.per_minute' => 100, 'ai.answer_reading.per_minute' => 100]);
    $limits = new FeatureLimits;

    foreach (['translation' => 3, 'critique' => 2, 'comment_grouping' => 1] as $feature => $n) {
        logCalls($user, $feature, $n - 1);
        // Fallback attempts, own-key calls, another user's calls and yesterday's calls are not counted.
        logCalls($user, $feature, 2, ['is_fallback' => true]);
        logCalls($user, $feature, 2, ['user_key' => true]);
        logCalls($other, $feature, 5);
        expect($limits->refusal($user, $feature))->toBeNull();
        logCalls($user, $feature, 1);
        expect($limits->refusal($user, $feature))->toContain("your $n ")->toContain('requests for today');
    }

    logCalls($user, 'help_chat', 1);
    expect((new HelpChatLimits)->budgetRefusal($user))->toBeNull();
    logCalls($user, 'help_chat', 1);
    expect((new HelpChatLimits)->budgetRefusal($user))->toContain('2 help chat requests');

    logCalls($user, 'answer_reading', 1);
    expect((new ReadingLimits)->refusal($user))->toBeNull();
    logCalls($user, 'answer_reading', 1);
    expect((new ReadingLimits)->refusal($user))->toBe(__('ai.reading_daily_allowance'));

    $old = AiUsageLog::where('user_id', $user->id)->where('feature', 'translation')->first();
    $old->forceFill(['created_at' => now()->subDay()])->save();
    expect($limits->refusal($user, 'translation'))->toBeNull();
});

it('refuses a comparison run past the daily runs and a compare step past the translation call cap', function () {
    $user = User::factory()->create();
    config(['ai.compare.daily_runs_per_user' => 2, 'ai.compare.per_minute' => 100, 'ai.limits.translation.daily_calls_per_user' => 4]);
    $limits = new CompareLimits;

    expect($limits->startRefusal($user))->toBeNull()->and($limits->startRefusal($user))->toBeNull()
        ->and($limits->startRefusal($user))->toBe(__('ai.compare_daily_runs', ['count' => 2]))
        // A comparison on the user's own keys is not counted against the runs.
        ->and($limits->startRefusal($user, true))->toBeNull();

    logCalls($user, 'translation', 3);
    expect($limits->stepRefusal($user))->toBeNull();
    logCalls($user, 'translation', 1);
    expect($limits->stepRefusal($user))->toContain('4 AI translation requests');
});

it('runs a call on the user\'s own key past every cap, never falls back to a server key, and logs it as user_key', function () {
    [$client, $transport] = ownKeyClient();
    $user = User::factory()->create();
    app(UserKeys::class)->save($user, 'openai', OWN_KEY);
    $this->actingAs($user);
    config(['ai.limits.translation.daily_calls_per_user' => 1, 'ai.limits.translation.daily_cost_per_user' => 0.0001,
        'ai.limits.translation.daily_cost_cap' => 0.0001, 'ai.limits.translation.per_minute' => 1, 'ai.user_keys.per_minute' => 5]);
    logCalls($user, 'translation', 3, ['cost' => 1.0]);
    $limits = new FeatureLimits;

    expect($client->usesOwnKey('translation'))->toBeTrue();
    for ($i = 0; $i < 5; $i++) {
        expect($limits->guarded($user, 'translation', fn () => $limits->refusal($user, 'translation'), fn () => $client->text('translation', 's', 'p'), $client->usesOwnKey('translation')))->toBeNull();
    }
    // The generous per-minute limit and the one-at-a-time lock still protect the server.
    expect($limits->guarded($user, 'translation', fn () => null, fn () => $client->text('translation', 's', 'p'), true))->toContain('too quickly');

    expect($transport->calls)->toHaveCount(5)
        ->and(array_unique(array_column($transport->calls, 'apiKey')))->toBe([OWN_KEY])
        ->and(AiUsageLog::where('user_key', true)->count())->toBe(5)
        ->and(FeatureLimits::spentToday('translation'))->toEqualWithDelta(3.0, 1e-9);

    // A failed own-key call is not retried on the server's groq key.
    [$client, $transport] = ownKeyClient([new RuntimeException('down', 503)]);
    expect(fn () => $client->text('translation', 's', 'p'))->toThrow(AiFailed::class)
        ->and(array_column($transport->calls, 'provider'))->toBe(['openai']);
});

it('never lets one user\'s key serve another user\'s call', function () {
    [$client, $transport] = ownKeyClient();
    $owner = User::factory()->create();
    app(UserKeys::class)->save($owner, 'openai', OWN_KEY);
    $other = User::factory()->create();
    $this->actingAs($other);

    expect($client->usesOwnKey('translation'))->toBeFalse()
        ->and($client->usesOwnKey('translation', new ModelChoice('openai', 'gpt-4o-mini')))->toBeFalse();
    $client->text('translation', 's', 'p', new ModelChoice('openai', 'gpt-4o-mini'));
    // openai has no server key, so only the server's groq fallback runs, on the server key.
    expect(array_column($transport->calls, 'provider'))->toBe(['groq'])
        ->and($transport->calls[0]['apiKey'])->toBeNull()
        ->and(AiUsageLog::sole()->user_key)->toBeFalse();
});

it('stores the key encrypted and shows only its last four characters, never the key, in responses, logs and audit', function () {
    $user = User::factory()->create();
    $c = Livewire::actingAs($user)->test(AiKeys::class)
        ->set('provider', 'openai')->set('apiKey', OWN_KEY)->call('save')
        ->assertHasNoErrors()->assertSet('apiKey', '')
        ->assertSee('WXYZ')->assertDontSee(OWN_KEY);
    expect(json_encode($c->snapshot))->not->toContain(OWN_KEY);

    $raw = DB::table('user_api_keys')->where('user_id', $user->id)->value('api_key');
    expect($raw)->not->toBe(OWN_KEY)->not->toContain(OWN_KEY)
        ->and(UserApiKey::sole()->api_key)->toBe(OWN_KEY)
        ->and(UserApiKey::sole()->toArray())->not->toHaveKey('api_key')
        ->and(json_encode(AuditEvent::all()->toArray()))->not->toContain(OWN_KEY)->toContain('ai_key.save');

    $this->actingAs($user)->get(route('profile'))->assertOk()->assertSee('WXYZ')->assertDontSee(OWN_KEY);

    // A key the validation refuses is cleared from the component too.
    Livewire::actingAs($user)->test(AiKeys::class)->set('provider', 'openai')->set('apiKey', 'short key')->call('save')
        ->assertHasErrors('apiKey')->assertSet('apiKey', '');

    Livewire::actingAs($user)->test(AiKeys::class)->call('delete', 'openai')->assertDontSee('WXYZ');
    expect(UserApiKey::count())->toBe(0);
});

it('tells the user their key was rejected without echoing the key or the provider message', function () {
    [$client] = ownKeyClient([new RuntimeException('HTTP 401: Incorrect API key provided: '.OWN_KEY, 401)]);
    $user = User::factory()->create();
    app(UserKeys::class)->save($user, 'openai', OWN_KEY);
    $this->actingAs($user);

    try {
        $client->text('translation', 's', 'p');
        $this->fail('expected AiFailed');
    } catch (AiFailed $e) {
        expect(FailureMessage::for($e))->toBe('Your OpenAI key was rejected. Check it on your profile page.');
    }
    expect(AiUsageLog::sole()->error)->not->toContain(OWN_KEY)->toContain('auth');
});

it('refuses ollama, unknown providers and any base URL for personal keys', function () {
    config(['ai.user_keys.providers' => ['openai', 'ollama', 'nope']]);
    expect(array_keys(UserKeys::providers()))->toBe(['openai']);
    $user = User::factory()->create();

    foreach (['ollama', 'nope', 'anthropic', ''] as $provider) {
        Livewire::actingAs($user)->test(AiKeys::class)->set('provider', $provider)->set('apiKey', OWN_KEY)->call('save')
            ->assertHasErrors('provider')->assertSet('apiKey', '');
    }
    expect(UserApiKey::count())->toBe(0);
    // The component has no URL field to set.
    expect(fn () => Livewire::actingAs($user)->test(AiKeys::class)->set('url', 'http://169.254.169.254/'))->toThrow(Exception::class);

    // A key saved for a provider that is later removed from the list is ignored.
    app(UserKeys::class)->save($user, 'openai', OWN_KEY);
    config(['ai.user_keys.providers' => ['groq']]);
    app(UserKeys::class)->forget($user);
    expect(app(UserKeys::class)->has($user, 'openai'))->toBeFalse();
});

it('hides the panel from AI-disabled and guest users and deletes keys with the user', function () {
    $user = User::factory()->create();
    app(UserKeys::class)->save($user, 'groq', OWN_KEY);
    $off = User::factory()->create(['ai_disabled' => true]);

    expect(AiKeys::visibleTo($user))->toBeTrue()->and(AiKeys::visibleTo($off))->toBeFalse();
    Livewire::actingAs($off)->test(AiKeys::class)->set('provider', 'groq')->set('apiKey', OWN_KEY)->call('save')->assertForbidden();

    $user->delete();
    expect(UserApiKey::count())->toBe(0);
});

it('treats a key that no longer decrypts (APP_KEY rotated) as no key instead of failing', function () {
    $user = User::factory()->create();
    app(UserKeys::class)->save($user, 'openai', OWN_KEY);
    DB::table('user_api_keys')->update(['api_key' => 'not-a-valid-payload']);
    app(UserKeys::class)->forget($user);

    expect(app(UserKeys::class)->has($user, 'openai'))->toBeFalse()
        ->and(app(UserKeys::class)->listFor($user))->toHaveCount(1);
});

it('keeps the help chat question checks for own-key calls', function () {
    config(['ai.help_chat.max_chars' => 10]);
    expect((new HelpChatLimits)->inputRefusal(str_repeat('x', 11)))->toContain('under 10 characters')
        ->and((new HelpChatLimits)->inputRefusal(''))->not->toBeNull();
});

it('treats a daily comparison cap of 0 as off', function () {
    $user = User::factory()->create();
    config(['ai.compare.daily_runs_per_user' => 0, 'ai.compare.per_minute' => 100]);
    $limits = new CompareLimits;

    foreach (range(1, 8) as $run) {
        expect($limits->startRefusal($user))->toBeNull();
    }
});

it('renders a working delete button and reports a delete only when a key was removed', function () {
    $user = User::factory()->create();
    app(UserKeys::class)->save($user, 'openai', 'sk-test-1234567890abcdef');

    $c = Livewire::actingAs($user)->test(AiKeys::class);
    expect($c->html())->toContain("wire:click=\"delete('openai')\"")->not->toContain('@js(');

    $c->call('delete', 'bogus')->assertSet('status', null);
    $c->call('delete', 'openai')->assertSet('status', __('ai.own_key_deleted'));
    expect(UserApiKey::count())->toBe(0);
});

it('refuses keys with markup characters', function () {
    $user = User::factory()->create();
    Livewire::actingAs($user)->test(AiKeys::class)
        ->set('provider', 'openai')->set('apiKey', 'sk-<script>alert(1)</script>12345')->call('save')
        ->assertHasErrors(['apiKey' => __('ai.own_key_bad_format')]);
});

it('shows the help chat allowance refusal in the user language', function () {
    $user = User::factory()->create();
    app()->setLocale('fr');
    config(['ai.help_chat.daily_tokens_per_user' => 1]);
    logCalls($user, 'help_chat', 1, ['input_tokens' => 5, 'output_tokens' => 5]);

    expect((new HelpChatLimits)->budgetRefusal($user))->toBe(__('ai.help_chat_allowance_used'))->toContain('demain');
});
