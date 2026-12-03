<?php

use App\Ai\AiResult;
use App\Ai\Contracts\AiClient;
use App\Ai\Contracts\AiTransport;
use App\Ai\Exceptions\AiFailed;
use App\Ai\Exceptions\AiUnavailable;
use App\Ai\FailureMessage;
use App\Ai\Testing\FakeTransport;
use App\Livewire\HelpChat;
use App\Models\Delegation;
use App\Models\QuestionTranslation;
use App\Models\Translation;
use App\Models\User;
use Database\Factories\QuestionFactory;
use Livewire\Livewire;

beforeEach(function () {
    config([
        'prism.providers.openai.api_key' => 'sk-test',
        'prism.providers.anthropic.api_key' => 'sk-ant-test',
        'ai.features.help_chat' => array_merge(config('ai.features.help_chat'), [
            'provider' => 'openai', 'model' => 'gpt-4o-mini', 'fallback_provider' => 'none', 'fallback_model' => '',
        ]),
        'ai.features.translation' => array_merge(config('ai.features.translation'), [
            'provider' => 'openai', 'model' => 'gpt-4o-mini', 'fallback_provider' => 'none', 'fallback_model' => '',
        ]),
        'ai.features.critique' => array_merge(config('ai.features.critique'), [
            'provider' => 'openai', 'model' => 'gpt-4o-mini', 'fallback_provider' => 'none', 'fallback_model' => '',
        ]),
    ]);
});

function failureChatUser(): User
{
    $delegation = Delegation::factory()->create(['name' => 'Gaul', 'code' => 'GAUL']);
    $user = User::factory()->withoutRole()->create();
    $user->grantRole('translator', $delegation);

    return $user;
}

function failureAsk(User $user, string $text)
{
    return Livewire::actingAs($user)->test(HelpChat::class, ['page' => 'dashboard'])->set('message', $text)->call('ask');
}

test('every failure category has its own sentence and a planted key stays out', function () {
    $secret = 'sk-FAKEKEY-should-not-leak';
    $cases = [
        [new AiFailed('x', 0, new RuntimeException($secret, 429)), 'ai.failure_busy', 'rate_limited'],
        [new AiFailed('x', 0, new RuntimeException("timed out $secret")), 'ai.failure_timeout', 'timeout'],
        [new AiFailed('x', 0, new RuntimeException($secret, 401)), 'ai.failure_not_set_up', 'auth'],
        [new AiFailed('x', 0, new RuntimeException($secret, 400)), 'ai.failure_bad_request', 'bad_request'],
        [new AiFailed('x', 0, new RuntimeException($secret, 503)), 'ai.failure_service', 'provider_error'],
        [new AiFailed('x', 0, new RuntimeException("connection reset $secret")), 'ai.failure_service', 'network'],
        [new AiFailed('x', 0, new RuntimeException($secret)), 'ai.failure_service', 'error'],
        [new AiFailed('x', 0, new RuntimeException($secret, 500), 'provider_error', true), 'ai.failure_busy', 'rate_limited'],
    ];

    foreach ($cases as [$error, $key, $category]) {
        expect(FailureMessage::for($error))->toBe(__($key))
            ->not->toContain('sk-FAKEKEY')
            ->and(FailureMessage::category($error))->toBe($category);
    }

    $off = AiUnavailable::noProvider('help_chat');
    expect(FailureMessage::for($off))->toBe(__('ai.failure_unavailable'))
        ->and(FailureMessage::category($off))->toBe('unavailable');
    $this->actingAs(User::factory()->create(['role_id' => 1]));
    expect(FailureMessage::for($off))->toBe(__('ai.failure_unavailable_host'));

    expect(FailureMessage::for(AiUnavailable::accessDenied()))->toBe(__('common.ai_disabled'));
    expect(FailureMessage::for(new AiUnavailable($secret)))->toBe(__('ai.failure_service'))->not->toContain($secret);
});

test('help chat shows the category and never the provider text', function (RuntimeException $thrown, string $key) {
    app()->instance(AiTransport::class, new FakeTransport([$thrown]));

    $html = failureAsk(failureChatUser(), 'hi')->assertSet('notice', __($key))->html();

    expect($html)->toContain(__($key))->not->toContain('sk-FAKEKEY');
})->with([
    'rate limited' => [new RuntimeException('busy sk-FAKEKEY', 429), 'ai.failure_busy'],
    'timeout' => [new RuntimeException('cURL error 28: Operation timed out sk-FAKEKEY'), 'ai.failure_timeout'],
    'auth' => [new RuntimeException('bad key sk-FAKEKEY', 401), 'ai.failure_not_set_up'],
    'bad request' => [new RuntimeException('rejected sk-FAKEKEY', 400), 'ai.failure_bad_request'],
    'provider' => [new RuntimeException('upstream sk-FAKEKEY', 503), 'ai.failure_service'],
    'network' => [new RuntimeException('could not resolve host sk-FAKEKEY'), 'ai.failure_service'],
    'other' => [new RuntimeException('nope sk-FAKEKEY'), 'ai.failure_service'],
]);

test('a rate limit on an earlier attempt is what the user is told', function () {
    config(['ai.features.help_chat.fallback_provider' => 'anthropic', 'ai.features.help_chat.fallback_model' => 'claude-haiku-4-5']);
    app()->instance(AiTransport::class, new FakeTransport([
        new RuntimeException('slow sk-FAKEKEY', 429),
        new RuntimeException('later sk-FAKEKEY', 503),
    ]));

    $html = failureAsk(failureChatUser(), 'hi')->assertSet('notice', __('ai.failure_busy'))->html();

    expect($html)->not->toContain('sk-FAKEKEY');
});

test('a fallback that succeeds shows the answer and no error', function () {
    config(['ai.features.help_chat.fallback_provider' => 'anthropic', 'ai.features.help_chat.fallback_model' => 'claude-haiku-4-5']);
    app()->instance(AiTransport::class, new FakeTransport([
        new RuntimeException('first sk-FAKEKEY', 503),
        new AiResult('Open the sections page.', 'anthropic', 'claude-haiku-4-5', 10, 5),
    ]));

    failureAsk(failureChatUser(), 'hi')->assertSet('notice', null)->assertSee('Open the sections page.')->assertDontSee('sk-FAKEKEY');
});

test('a feature with no usable model tells the user it is off, and tells a host where', function () {
    config([
        'prism.providers.openai.api_key' => '',
        'prism.providers.anthropic.api_key' => '',
        'ai.features.translation.provider' => 'none',
        'ai.features.translation.model' => '',
        'ai.features.translation.fallback_provider' => 'none',
        'ai.features.translation.fallback_model' => '',
    ]);
    $client = app(AiClient::class);

    $this->actingAs(User::factory()->create());
    expect(fn () => $client->text('translation', 's', 'p'))->toThrow(function (AiUnavailable $e) {
        expect($e->noProvider)->toBeTrue()
            ->and(FailureMessage::for($e))->toBe(__('ai.failure_unavailable'))
            ->and($e->getMessage())->not->toContain('sk-');
    });

    $this->actingAs(User::factory()->create(['role_id' => 1]));
    expect(fn () => $client->text('translation', 's', 'p'))->toThrow(function (AiUnavailable $e) {
        expect(FailureMessage::for($e))->toBe(__('ai.failure_unavailable_host'));
    });
});

test('translation shows the timeout category and hides a planted key', function () {
    $delegation = Delegation::factory()->create(['name' => 'Gaul']);
    $translation = Translation::factory()->create(['delegation_id' => $delegation->id, 'language' => 'French']);
    $qt = QuestionTranslation::factory()->create([
        'question_id' => QuestionFactory::new()->create()->id,
        'translation_id' => $translation->id,
    ]);
    $leader = User::factory()->create(['role_id' => 3, 'team' => 'gaul']);
    app()->instance(AiTransport::class, new FakeTransport([
        new RuntimeException('timed out sk-FAKEKEY', 408),
    ]));

    $this->actingAs($leader)->post(route('AItranslation', $qt->id))
        ->assertRedirect()
        ->assertSessionHas('error', __('ai.failure_timeout'));
    expect(session('error'))->not->toContain('sk-FAKEKEY');
});
