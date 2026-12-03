<?php

use App\Ai\Contracts\AiClient;
use App\Ai\Contracts\AiTransport;
use App\Ai\ModelAllowlist;
use App\Ai\ModelChoice;
use App\Ai\Testing\FakeAiClient;
use App\Ai\Testing\FakeTransport;
use App\Livewire\AiDefaults;
use App\Livewire\AiModelPicker;
use App\Livewire\HelpChat;
use App\Models\AiFeatureModel;
use App\Models\AiUsageLog;
use App\Models\Delegation;
use App\Models\QuestionTranslation;
use App\Models\Translation;
use App\Models\User;
use App\Models\UserAiDefault;
use App\Support\GuestSession;
use Database\Factories\QuestionFactory;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Livewire\Livewire;

beforeEach(function () {
    $this->withoutMiddleware(VerifyCsrfToken::class);
    config([
        'prism.providers.openai.api_key' => 'sk-test',
        'prism.providers.anthropic.api_key' => 'sk-ant-test',
        'prism.providers.groq.api_key' => 'g-test',
        'ai.features.translation' => array_merge(config('ai.features.translation'), [
            'provider' => 'openai', 'model' => 'gpt-4o-mini', 'fallback_provider' => 'none', 'fallback_model' => '',
        ]),
        'ai.features.help_chat.provider' => 'openai',
        'ai.features.help_chat.model' => 'gpt-4o-mini',
    ]);
});

function approve(string $feature, string $provider, string $model, bool $default = false): void
{
    AiFeatureModel::create(compact('feature', 'provider', 'model') + ['is_default' => $default]);
}

function translator(): User
{
    $user = User::factory()->withoutRole()->create();
    $user->grantPermission('translate');

    return $user;
}

test('resolution uses a pick, then the user default, then the global default, then the feature settings', function () {
    approve('translation', 'openai', 'gpt-4o-mini', true);
    approve('translation', 'anthropic', 'claude-haiku-4-5');
    $user = translator();
    $other = User::factory()->create(['role_id' => 3, 'team' => 'gaul']);
    UserAiDefault::create(['user_id' => $other->id, 'feature' => 'translation', 'provider' => 'openai', 'model' => 'gpt-4o-mini']);
    UserAiDefault::create(['user_id' => $user->id, 'feature' => 'translation', 'provider' => 'anthropic', 'model' => 'claude-haiku-4-5']);
    $this->actingAs($user);
    $allowlist = app(ModelAllowlist::class);

    $pick = $allowlist->resolve('translation', 'openai|gpt-4o-mini');
    expect($pick->model)->toBe('gpt-4o-mini')->and($pick->byUser)->toBeTrue()->and($pick->source)->toBe(ModelChoice::PICK);

    $own = $allowlist->resolve('translation', null);
    expect($own->model)->toBe('claude-haiku-4-5')->and($own->byUser)->toBeFalse()->and($own->source)->toBe(ModelChoice::USER);
    expect($allowlist->resolve('translation', '')->source)->toBe(ModelChoice::USER);

    UserAiDefault::where('user_id', $user->id)->delete();
    $global = $allowlist->resolve('translation', null);
    expect($global->model)->toBe('gpt-4o-mini')->and($global->source)->toBe(ModelChoice::GLOBAL);

    AiFeatureModel::query()->delete();
    UserAiDefault::create(['user_id' => $user->id, 'feature' => 'translation', 'provider' => 'anthropic', 'model' => 'claude-haiku-4-5']);
    expect($allowlist->resolve('translation', 'anthropic|claude-haiku-4-5'))->toBeNull();

    $transport = new FakeTransport;
    app()->instance(AiTransport::class, $transport);
    app(AiClient::class)->text('translation', 's', 'p', null);
    expect($transport->calls[0]['model'])->toBe('gpt-4o-mini')
        ->and(AiUsageLog::first()->source)->toBe(ModelChoice::SETTINGS)
        ->and(AiUsageLog::first()->chosen_by_user)->toBeFalse()
        ->and(UserAiDefault::where('user_id', $other->id)->value('model'))->toBe('gpt-4o-mini');
});

test('an unapproved or non-vision user default is skipped', function () {
    approve('translation', 'openai', 'gpt-4o-mini', true);
    $user = translator();
    UserAiDefault::create(['user_id' => $user->id, 'feature' => 'translation', 'provider' => 'openai', 'model' => 'gpt-4o']);
    $this->actingAs($user);
    $skipped = app(ModelAllowlist::class)->resolve('translation', null);
    expect($skipped->model)->toBe('gpt-4o-mini')->and($skipped->source)->toBe(ModelChoice::GLOBAL);

    approve('answer_reading', 'groq', 'llama-3.3-70b-versatile', true);
    approve('answer_reading', 'openai', 'gpt-4o');
    UserAiDefault::create(['user_id' => $user->id, 'feature' => 'answer_reading', 'provider' => 'groq', 'model' => 'llama-3.3-70b-versatile']);
    $vision = app(ModelAllowlist::class)->resolve('answer_reading', null);
    expect($vision->model)->toBe('gpt-4o')->and($vision->source)->toBe(ModelChoice::GLOBAL);
});

test('the user can set and clear only their own default', function () {
    approve('translation', 'openai', 'gpt-4o-mini', true);
    approve('translation', 'anthropic', 'claude-haiku-4-5');
    $user = translator();
    $other = User::factory()->create(['role_id' => 3, 'team' => 'gaul']);
    UserAiDefault::create(['user_id' => $other->id, 'feature' => 'translation', 'provider' => 'openai', 'model' => 'gpt-4o-mini']);

    Livewire::actingAs($user)->test(AiModelPicker::class, ['feature' => 'translation', 'name' => 'translation_choice'])
        ->set('choice', 'anthropic|claude-haiku-4-5')->call('setDefault')->assertSet('notice', __('ai.default_saved'));

    expect(UserAiDefault::where('user_id', $user->id)->value('model'))->toBe('claude-haiku-4-5')
        ->and(UserAiDefault::where('user_id', $other->id)->value('model'))->toBe('gpt-4o-mini');

    Livewire::actingAs($user)->test(AiModelPicker::class, ['feature' => 'translation', 'name' => 'translation_choice'])
        ->call('clearDefault')->assertSet('notice', __('ai.default_cleared'));
    expect(UserAiDefault::where('user_id', $user->id)->exists())->toBeFalse()
        ->and(UserAiDefault::where('user_id', $other->id)->exists())->toBeTrue();
});

test('a bad choice is refused and nothing is stored', function (string $choice) {
    approve('translation', 'openai', 'gpt-4o-mini', true);
    $user = translator();

    Livewire::actingAs($user)->test(AiModelPicker::class, ['feature' => 'translation', 'name' => 'translation_choice'])
        ->set('choice', $choice)->call('setDefault')->assertHasErrors('choice');
    expect(UserAiDefault::count())->toBe(0);
})->with([
    'empty' => '',
    'not approved' => 'openai|gpt-4o',
    'injection' => "openai|gpt-4o-mini' OR 1=1 --",
    'too long' => str_repeat('a', 201),
]);

test('a feature the user cannot use and a path-like feature are refused', function (string $feature) {
    approve('translation', 'openai', 'gpt-4o-mini', true);
    approve('answer_reading', 'openai', 'gpt-4o', true);

    Livewire::actingAs(translator())->test(AiDefaults::class)->call('clearDefault', $feature)->assertForbidden();
    expect(UserAiDefault::count())->toBe(0);
})->with(['answer_reading', '../translation']);

test('a padded feature name is refused', function () {
    approve('translation', 'openai', 'gpt-4o-mini', true);
    $user = translator();
    UserAiDefault::create(['user_id' => $user->id, 'feature' => 'translation', 'provider' => 'openai', 'model' => 'gpt-4o-mini']);

    Livewire::actingAs($user)->test(AiDefaults::class)->call('clearDefault', 'translation ')->assertForbidden();
    expect(UserAiDefault::count())->toBe(1);
});

test('a guest session cannot save a default', function () {
    approve('translation', 'openai', 'gpt-4o-mini', true);
    approve('translation', 'anthropic', 'claude-haiku-4-5');
    $user = translator();

    $this->withSession([GuestSession::KEY => true]);
    Livewire::actingAs($user)->test(AiModelPicker::class, ['feature' => 'translation', 'name' => 'translation_choice'])
        ->set('choice', 'anthropic|claude-haiku-4-5')->call('setDefault')->assertForbidden();

    expect(UserAiDefault::count())->toBe(0);
});

test('a guest session never reads the shared account default', function () {
    approve('translation', 'openai', 'gpt-4o-mini', true);
    approve('translation', 'anthropic', 'claude-haiku-4-5');
    $user = translator();
    UserAiDefault::create(['user_id' => $user->id, 'feature' => 'translation', 'provider' => 'anthropic', 'model' => 'claude-haiku-4-5']);
    $this->actingAs($user);
    expect(app(ModelAllowlist::class)->resolve('translation', null)->source)->toBe(ModelChoice::USER);

    $this->withSession([GuestSession::KEY => true]);
    $choice = app(ModelAllowlist::class)->resolve('translation', null);
    expect($choice->source)->toBe(ModelChoice::GLOBAL)->and($choice->model)->toBe('gpt-4o-mini');
});

test('a read-only user sets and clears a default through Livewire', function () {
    approve('help_chat', 'openai', 'gpt-4o-mini', true);
    approve('help_chat', 'openai', 'gpt-4o');
    $user = User::factory()->readOnly()->create();

    Livewire::actingAs($user)->test(AiModelPicker::class, ['feature' => 'help_chat', 'name' => 'model'])
        ->set('choice', 'openai|gpt-4o')->call('setDefault')->assertOk();
    expect(UserAiDefault::where('user_id', $user->id)->value('model'))->toBe('gpt-4o');

    Livewire::actingAs($user)->test(AiDefaults::class)->call('clearDefault', 'help_chat')->assertOk();
    expect(UserAiDefault::where('user_id', $user->id)->exists())->toBeFalse();
});

test('a user cannot set a default for a feature they cannot use', function () {
    approve('answer_reading', 'openai', 'gpt-4o', true);
    $user = translator();

    Livewire::actingAs($user)->test(AiModelPicker::class, ['feature' => 'answer_reading', 'name' => 'choice'])
        ->call('setDefault')->assertForbidden();
    expect(UserAiDefault::count())->toBe(0);
});

test('an account with AI off sees no defaults section', function () {
    approve('help_chat', 'openai', 'gpt-4o-mini', true);
    $user = User::factory()->readOnly()->create();
    $this->actingAs($user)->get(route('profile'))->assertOk()->assertSee(__('ai.ai_defaults'));

    $user->forceFill(['ai_disabled' => true])->save();
    $this->actingAs($user)->get(route('profile'))->assertOk()->assertDontSee(__('ai.ai_defaults'));
    Livewire::actingAs($user)->test(AiModelPicker::class, ['feature' => 'help_chat', 'name' => 'model'])
        ->call('setDefault')->assertForbidden();
    expect(UserAiDefault::count())->toBe(0);
});

test('the profile lists the user default or the global default and the picker names both', function () {
    approve('translation', 'openai', 'gpt-4o-mini', true);
    approve('translation', 'anthropic', 'claude-haiku-4-5');
    approve('critique', 'openai', 'gpt-4o-mini', true);
    $user = translator();

    Livewire::actingAs($user)->test(AiModelPicker::class, ['feature' => 'translation', 'name' => 'translation_choice'])
        ->set('choice', 'anthropic|claude-haiku-4-5')->call('setDefault');
    $this->actingAs($user)->get(route('profile'))->assertOk()
        ->assertSee(__('ai.your_default_model', ['model' => 'Anthropic / claude-haiku-4-5']))
        ->assertSee(__('ai.global_default_model', ['model' => 'OpenAI / gpt-4o-mini']));

    Livewire::actingAs($user)->test(AiDefaults::class)->call('clearDefault', 'translation')->assertOk();
    $this->actingAs($user)->get(route('profile'))->assertOk()
        ->assertDontSee(__('ai.your_default_model', ['model' => 'Anthropic / claude-haiku-4-5']))
        ->assertSee(__('ai.global_default_model', ['model' => 'OpenAI / gpt-4o-mini']));
});

test('the picker marks the global default, the user default and a stale one', function () {
    approve('translation', 'openai', 'gpt-4o-mini', true);
    approve('translation', 'anthropic', 'claude-haiku-4-5');
    [$qt, $user] = (function () {
        $delegation = Delegation::factory()->create(['name' => 'Gaul']);
        $translation = Translation::factory()->create(['delegation_id' => $delegation->id, 'language' => 'French']);
        $qt = QuestionTranslation::factory()->create([
            'question_id' => QuestionFactory::new()->create()->id,
            'translation_id' => $translation->id,
        ]);

        return [$qt, User::factory()->create(['role_id' => 3, 'team' => 'gaul'])];
    })();
    $this->app->instance(AiClient::class, new FakeAiClient(['translation' => 'x', 'critique' => 'y']));
    UserAiDefault::create(['user_id' => $user->id, 'feature' => 'translation', 'provider' => 'anthropic', 'model' => 'claude-haiku-4-5']);

    $html = $this->actingAs($user)->get(route('question-translation.editor', $qt->id))->assertOk()->getContent();
    expect($html)->toContain('value="anthropic|claude-haiku-4-5" selected')
        ->toContain(__('ai.your_default'))
        ->toContain(__('ai.global_default'))
        ->toContain(__('ai.set_as_my_default'));

    UserAiDefault::where('user_id', $user->id)->update(['model' => 'retired-model']);
    $this->actingAs($user)->get(route('question-translation.editor', $qt->id))->assertOk()
        ->assertSee(__('ai.default_no_longer_offered'));
});

test('a call records which level chose the model and a pick is the only one flagged as chosen', function () {
    approve('translation', 'openai', 'gpt-4o-mini', true);
    approve('translation', 'anthropic', 'claude-haiku-4-5');
    $user = translator();
    UserAiDefault::create(['user_id' => $user->id, 'feature' => 'translation', 'provider' => 'anthropic', 'model' => 'claude-haiku-4-5']);
    $transport = new FakeTransport;
    app()->instance(AiTransport::class, $transport);
    $this->actingAs($user);

    $own = app(ModelAllowlist::class)->resolve('translation', null);
    app(AiClient::class)->text('translation', 's', 'p', $own);
    $pick = app(ModelAllowlist::class)->resolve('translation', 'openai|gpt-4o-mini');
    app(AiClient::class)->text('translation', 's', 'p', $pick);

    $logs = AiUsageLog::orderBy('id')->get();
    expect($logs[0]->source)->toBe(ModelChoice::USER)->and($logs[0]->chosen_by_user)->toBeFalse()->and($logs[0]->model)->toBe('claude-haiku-4-5');
    expect($logs[1]->source)->toBe(ModelChoice::PICK)->and($logs[1]->chosen_by_user)->toBeTrue()->and($logs[1]->model)->toBe('gpt-4o-mini');
});

test('the preselected default posted back is not a pick, a different approved model is', function () {
    approve('translation', 'openai', 'gpt-4o-mini', true);
    approve('translation', 'anthropic', 'claude-haiku-4-5');
    $qt = QuestionTranslation::factory()->create([
        'question_id' => QuestionFactory::new()->create()->id,
        'translation_id' => Translation::factory()->create(['delegation_id' => Delegation::factory()->create(['name' => 'Gaul'])->id, 'language' => 'French'])->id,
    ]);
    $user = User::factory()->create(['role_id' => 3, 'team' => 'gaul']);
    UserAiDefault::create(['user_id' => $user->id, 'feature' => 'translation', 'provider' => 'anthropic', 'model' => 'claude-haiku-4-5']);
    app()->instance(AiTransport::class, new FakeTransport);

    $this->actingAs($user)->post(route('AItranslation', ['questionTranslationId' => $qt->id, 'translation_choice' => 'anthropic|claude-haiku-4-5']))->assertOk();
    $this->actingAs($user)->post(route('AItranslation', ['questionTranslationId' => $qt->id, 'translation_choice' => 'openai|gpt-4o-mini']))->assertOk();

    $logs = AiUsageLog::orderBy('id')->get();
    expect($logs[0]->source)->toBe(ModelChoice::USER)->and((bool) $logs[0]->chosen_by_user)->toBeFalse()->and($logs[0]->model)->toBe('claude-haiku-4-5')
        ->and($logs[1]->source)->toBe(ModelChoice::PICK)->and((bool) $logs[1]->chosen_by_user)->toBeTrue()->and($logs[1]->model)->toBe('gpt-4o-mini');

    UserAiDefault::query()->delete();
    $this->actingAs($user)->post(route('AItranslation', ['questionTranslationId' => $qt->id, 'translation_choice' => 'openai|gpt-4o-mini']))->assertOk();
    $last = AiUsageLog::orderByDesc('id')->first();
    expect($last->source)->toBe(ModelChoice::GLOBAL)->and((bool) $last->chosen_by_user)->toBeFalse();
});

test('the picker shows the default buttons only with several models and a usable feature', function () {
    approve('translation', 'openai', 'gpt-4o-mini', true);
    $mount = fn (User $u) => Livewire::actingAs($u)->test(AiModelPicker::class, ['feature' => 'translation', 'name' => 'translation_choice']);

    $mount(translator())->assertDontSeeHtml('wire:click="setDefault"');

    approve('translation', 'anthropic', 'claude-haiku-4-5');
    $mount(translator())->assertSeeHtml('wire:click="setDefault"')->assertSeeHtml('wire:click="clearDefault"');
    $mount(User::factory()->readOnly()->create())->assertDontSeeHtml('wire:click="setDefault"');
});

test('the help chat sets and clears a default, also for a read-only user, and refuses a guest or AI-off account', function () {
    approve('help_chat', 'openai', 'gpt-4o-mini', true);
    approve('help_chat', 'openai', 'gpt-4o');
    $user = User::factory()->readOnly()->create();

    Livewire::actingAs($user)->test(HelpChat::class)->set('model', 'openai|gpt-4o')->call('setDefault')
        ->assertSet('notice', __('ai.default_saved'));
    expect(UserAiDefault::where('user_id', $user->id)->value('model'))->toBe('gpt-4o');

    Livewire::actingAs($user)->test(HelpChat::class)->assertSet('model', 'openai|gpt-4o')->call('clearDefault')
        ->assertSet('notice', __('ai.default_cleared'))->assertSet('model', 'openai|gpt-4o-mini');
    expect(UserAiDefault::count())->toBe(0);

    $this->withSession([GuestSession::KEY => true]);
    Livewire::actingAs($user)->test(HelpChat::class)->set('model', 'openai|gpt-4o')->call('setDefault')->assertForbidden();
    $this->withSession([GuestSession::KEY => false]);

    $user->forceFill(['ai_disabled' => true])->save();
    Livewire::actingAs($user)->test(HelpChat::class)->set('model', 'openai|gpt-4o')->call('setDefault')->assertForbidden();
    expect(UserAiDefault::count())->toBe(0);

    $user->forceFill(['ai_disabled' => false])->save();
    UserAiDefault::create(['user_id' => $user->id, 'feature' => 'help_chat', 'provider' => 'openai', 'model' => 'gpt-4o']);
    $user->forceFill(['ai_disabled' => true])->save();
    Livewire::actingAs($user)->test(HelpChat::class)->call('clearDefault')->assertForbidden();
    expect(UserAiDefault::count())->toBe(1);
});
