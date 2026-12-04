<?php

use App\Ai\AiAccess;
use App\Ai\AiSettings;
use App\Ai\Contracts\AiClient;
use App\Ai\Limits\FeatureLimits;
use App\Ai\ManagedAiClient;
use App\Ai\Testing\FakeAiClient;
use App\Ai\Testing\FakeTransport;
use App\Livewire\HelpChat;
use App\Models\Delegation;
use App\Models\QuestionTranslation;
use App\Models\TestAccountRequest;
use App\Models\Translation;
use App\Models\User;
use App\Support\Permissions;
use App\Support\ProvisionException;
use App\Support\TestAccountProvisioner;
use Database\Factories\QuestionFactory;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Livewire\Volt\Volt;

const GEN_AI_FEATURES = ['translation', 'critique', 'comment_grouping', 'help_chat', 'answer_reading'];

beforeEach(function () {
    Permissions::install();
    RateLimiter::clear('team-generator:'.sha1('127.0.0.1'));
    config(['olym.team_generator.enabled' => true, 'olym.team_generator.per_ip_per_day' => 1, 'olym.provision.daily_cap' => 100]);
});

// Livewire test calls always come from 127.0.0.1; other addresses are tested on the provisioner.
function generate(string $country = 'MYS', array $extra = [])
{
    $test = Volt::test('pages.auth.login')->set('teamCountry', $country);
    foreach ($extra as $k => $v) {
        $test->set($k, $v);
    }

    return $test->call('generateTeam');
}

function generatedTeam(string $country = 'MYS'): array
{
    generate($country)->assertHasNoErrors()->assertSee('they will not be shown again');
    $row = TestAccountRequest::latest('id')->first();

    return [Delegation::where('code', $row->delegation_code)->first(), User::whereIn('id', $row->user_ids)->orderBy('id')->get()];
}

function aiEverywhere(): FakeAiClient
{
    $fake = new FakeAiClient(array_fill_keys(GEN_AI_FEATURES, 'reply'));
    app()->instance(AiClient::class, $fake);

    return $fake;
}

it('creates one delegation with a leader, a grader, a translator and a reviewer, capped AI, expiring after the generator TTL, shown once', function () {
    $this->freezeTime();
    Delegation::create(['name' => 'x', 'tag' => 'FRA', 'number' => 10]);
    $page = generate('FRA')->assertHasNoErrors()
        ->assertSee('Copy these now: they will not be shown again.')
        ->assertSee('FRA-11')
        ->assertSee('fra-11-leader@demo.test')->assertSee('fra-11-grader@demo.test')->assertSee('fra-11-translator@demo.test')
        ->assertSee(route('login'));

    $row = TestAccountRequest::sole();
    $delegation = Delegation::where('code', 'FRA-11')->sole();
    $users = User::whereIn('id', $row->user_ids)->orderBy('id')->get();
    expect($users)->toHaveCount(4)
        ->and($row->requester)->toBeNull()
        ->and($row->ip_hash)->toHaveLength(64)->not->toContain('127.0.0.1')
        ->and(\Illuminate\Support\Carbon::parse($delegation->expires_at)->diffInSeconds(now()->addDays(14), true))->toBeLessThan(2)
        ->and($row->expires_at->diffInSeconds(now()->addDays(14), true))->toBeLessThan(2);

    foreach (['leader', 'grader', 'translator', 'reviewer'] as $i => $bundle) {
        $user = $users[$i];
        expect($user->email)->toBe("fra-11-$bundle@demo.test")
            ->and($user->ai_disabled)->toBeFalse()
            ->and(\Illuminate\Support\Carbon::parse($user->expires_at)->diffInSeconds(now()->addDays(14), true))->toBeLessThan(2)
            ->and(array_keys($user->permissionMap()))->toBe([$delegation->id])
            ->and($user->isGloballyGranted('view'))->toBeFalse();
    }
    expect($users[0]->hasPermissionIn('grade', $delegation))->toBeTrue()
        ->and($users[1]->hasPermissionIn('grade', $delegation))->toBeTrue()
        ->and($users[1]->hasPermissionIn('translate', $delegation))->toBeFalse()
        ->and($users[2]->hasPermissionIn('translate', $delegation))->toBeTrue()
        ->and($users[2]->hasPermissionIn('grade', $delegation))->toBeFalse()
        ->and($users[3]->hasPermissionIn('review', $delegation))->toBeTrue()
        ->and($users[3]->hasPermissionIn('grade', $delegation))->toBeFalse()
        ->and($users[3]->hasPermissionIn('translate', $delegation))->toBeFalse();

    // The passwords live only in that one response: not in the snapshot, the DB request row or a later render.
    $password = (fn () => $this->generated)->call($page->instance())['accounts'][0]['password'];
    expect(json_encode($page->snapshot))->not->toContain($password)
        ->and(json_encode($row->getAttributes()))->not->toContain($password);
    $page->call('$refresh')->assertDontSee($password)->assertDontSee('they will not be shown again');
    $this->get('/login')->assertDontSee($password);
});

it('lets every generated account log in', function () {
    $page = generate('DEU');
    $accounts = (fn () => $this->generated)->call($page->instance())['accounts'];
    foreach ($accounts as $account) {
        Volt::test('pages.auth.login')->set('form.login', $account['email'])->set('form.password', $account['password'])->call('login')->assertHasNoErrors();
        $this->assertAuthenticated();
        auth()->logout();
    }
});

it('numbers after existing codes and skips taken addresses', function () {
    Delegation::create(['name' => 'a', 'tag' => 'MYS', 'number' => 12]);
    User::factory()->create(['email' => 'mys-13-grader@demo.test']);
    generate('MYS')->assertSee('MYS-14');
    expect(User::where('email', 'mys-13-grader@demo.test')->count())->toBe(1);
});

it('hides the control and refuses the action while the flag is off', function () {
    config(['olym.team_generator.enabled' => false]);
    $this->get('/login')->assertOk()->assertDontSee('Generate team accounts');
    generate()->assertStatus(404);
    expect(User::count())->toBe(0);

    config(['olym.team_generator.enabled' => true]);
    $this->get('/login')->assertSee('Generate team accounts')->assertSee('id="team-country"', false)
        ->assertSee('<option value="MYS">', false)->assertSee('Malaysia (Malay)', false)
        ->assertDontSee('<option value="USA">', false);
});

it('requires a listed country and refuses tampered values', function (string $country) {
    generate($country)->assertHasErrors('teamCountry');
    expect(User::count())->toBe(0)->and(TestAccountRequest::count())->toBe(0);
})->with(['', 'XXX', 'usa ', 'USA,FRA', "USA'--", '<b>USA</b>', 'U']);

it('accepts a lower-case listed code only as sent by the select, upper case', function () {
    generate('usa')->assertHasErrors('teamCountry');
    generate('mys')->assertHasErrors('teamCountry');
    generate('MYS')->assertHasNoErrors()->assertSee('MYS-10');
});

it('allows one team per IP per day', function () {
    generate('MYS')->assertHasNoErrors();
    generate('FRA')->assertSee('already generated from your network today');
    expect(TestAccountRequest::count())->toBe(1);

    $provisioner = app(TestAccountProvisioner::class);
    expect($provisioner->generateTeam('FRA', '10.0.0.2')['delegation'])->toBe('FRA-10')
        ->and(fn () => $provisioner->generateTeam('DEU', '10.0.0.2'))->toThrow(ProvisionException::class, 'already generated');

    config(['olym.team_generator.per_ip_per_day' => 2]);
    expect($provisioner->generateTeam('DEU', '10.0.0.2')['delegation'])->toBe('DEU-10');

    $this->travel(25)->hours();
    generate('FRA')->assertHasNoErrors()->assertSee('FRA-11');
});

it('keeps the generator daily cap apart from the host provisioning cap', function () {
    config(['olym.provision.daily_cap' => 1, 'olym.team_generator.daily_cap' => 2, 'olym.team_generator.per_ip_per_day' => 10]);
    $provisioner = app(TestAccountProvisioner::class);
    $provisioner->generateTeam('DEU', '10.0.0.1');
    $provisioner->generateTeam('MYS', '10.0.0.2');
    generate('FRA')->assertSee('daily limit of test accounts is reached');

    // Guests used up their cap; the host still gets its own.
    $this->artisan('olym:provision', ['--country' => 'MYS', '--perms' => 'grader'])->assertExitCode(0);
    $this->artisan('olym:provision', ['--country' => 'MYS', '--perms' => 'grader'])->assertExitCode(TestAccountProvisioner::EXIT_DAILY_CAP);
    expect(TestAccountRequest::count())->toBe(3);
});

it('counts an IPv6 /64 as one network for the per-IP limit', function () {
    $provisioner = app(TestAccountProvisioner::class);
    $provisioner->generateTeam('FRA', '2001:db8:1:2::1');
    expect(fn () => $provisioner->generateTeam('DEU', '2001:db8:1:2:ffff:1:2:3'))->toThrow(ProvisionException::class, 'already generated')
        ->and($provisioner->generateTeam('DEU', '2001:db8:1:3::1')['delegation'])->toBe('DEU-10')
        ->and(TestAccountProvisioner::network('10.1.2.3'))->toBe('10.1.2.3');
});

it('silently refuses a filled honeypot', function () {
    generate('USA', ['website' => 'http://spam.test'])->assertSee('Could not generate a team');
    expect(User::count())->toBe(0);
});

it('throttles rapid attempts per IP', function () {
    foreach (range(1, 5) as $_) {
        generate('XXX');
    }
    generate('USA')->assertSee('Too many attempts');
    expect(User::count())->toBe(0);
});

it('expires a generated team after its TTL like provisioned accounts', function () {
    config(['olym.team_generator.ttl_days' => 3]);
    [$delegation, $users] = generatedTeam();
    $this->actingAs($users[0])->get('/dashboard')->assertOk();

    $this->travel(4)->days();
    $this->get('/dashboard')->assertRedirect();
    $this->assertGuest();
    Volt::test('pages.auth.login')->set('form.login', $users[1]->username)->set('form.password', 'x')->call('login')->assertHasErrors('form.login');

    $this->artisan('olym:expire-test-accounts')->assertExitCode(0);
    expect(User::whereIn('id', $users->pluck('id'))->count())->toBe(0)
        ->and(Delegation::find($delegation->id))->toBeNull();
});

it('gives a generated user AI on the server keys, capped per day, and the host switch still turns it off', function () {
    [, $users] = generatedTeam();
    $fake = aiEverywhere();
    $user = $users[2];
    $this->actingAs($user);

    foreach (GEN_AI_FEATURES as $feature) {
        expect(app(AiClient::class)->available($feature))->toBeTrue();
    }
    expect(HelpChat::visibleTo($user))->toBeTrue();

    // users.ai_disabled stays the host's per-account switch.
    $user->forceFill(['ai_disabled' => true])->save();
    $ran = false;
    expect(app(AiClient::class)->available('translation'))->toBeFalse()
        ->and((new FeatureLimits)->guarded($user, 'translation', fn () => null, function () use (&$ran) {
            $ran = true;
        }))->toBe(AiAccess::REFUSAL)->and($ran)->toBeFalse();
    expect($fake->calls)->toBe([]);
});

it('caps a generated user on the real client: the N+1th translation of the day is refused', function () {
    config(['prism.providers.openai.api_key' => 'sk-test', 'ai.features.translation.provider' => 'openai', 'ai.features.translation.model' => 'gpt-4o-mini',
        'ai.limits.translation.daily_calls_per_user' => 2, 'ai.limits.translation.per_minute' => 50]);
    $transport = new FakeTransport;
    $client = new ManagedAiClient(app(AiSettings::class), $transport);
    [, $users] = generatedTeam();
    $user = $users[2];
    $this->actingAs($user);
    $limits = new FeatureLimits;

    $refusals = [];
    for ($i = 0; $i < 3; $i++) {
        $refusals[] = $limits->guarded($user, 'translation', fn () => $limits->refusal($user, 'translation'), fn () => $client->text('translation', 's', 'p'));
    }
    expect($refusals[0])->toBeNull()->and($refusals[1])->toBeNull()
        ->and($refusals[2])->toContain('2 AI translation requests')
        ->and($transport->calls)->toHaveCount(2)
        ->and($transport->calls[0]['apiKey'])->toBeNull();
});

it('shows the AI buttons to a generated translator and runs the AI translate endpoint', function () {
    [$delegation, $users] = generatedTeam();
    $fake = aiEverywhere();
    $translation = Translation::where('delegation_id', $delegation->id)->sole();
    $qt = QuestionTranslation::factory()->create(['question_id' => QuestionFactory::new()->create()->id, 'translation_id' => $translation->id]);
    $translator = $users[2];

    $this->actingAs($translator)->get(route('question-translation.editor', $qt->id))->assertOk()
        ->assertSee('Generate AI Translation');
    $this->actingAs($translator)->post(route('AItranslation', $qt->id))->assertOk();
    expect(array_column($fake->calls, 'feature'))->toContain('translation');
});

it('keeps AI for a normal user', function () {
    generatedTeam();
    $fake = aiEverywhere();
    $delegation = Delegation::factory()->create();
    $translation = Translation::factory()->create(['delegation_id' => $delegation->id, 'language' => 'French']);
    $qt = QuestionTranslation::factory()->create(['question_id' => QuestionFactory::new()->create()->id, 'translation_id' => $translation->id]);
    $leader = User::factory()->create(['role_id' => 3, 'team' => $delegation->code]);

    $this->actingAs($leader)->get(route('question-translation.editor', $qt->id))->assertSee('Generate AI Translation');
    $this->actingAs($leader)->post(route('AItranslation', $qt->id))->assertOk();
    expect(array_column($fake->calls, 'feature'))->toBe(['translation', 'critique'])
        ->and(HelpChat::visibleTo($leader))->toBeTrue();
});

it('refuses a generated leader the drafts of another delegation', function () {
    [, $users] = generatedTeam();
    $other = Delegation::factory()->create();
    $translation = Translation::factory()->create(['delegation_id' => $other->id]);
    $qt = QuestionTranslation::factory()->create(['question_id' => QuestionFactory::new()->create()->id, 'translation_id' => $translation->id]);

    $this->actingAs($users[0])->get(route('question-translation.editor', $qt->id))->assertForbidden();
    $this->actingAs($users[0])->post(route('AItranslation', $qt->id))->assertForbidden();
});

it('leaves the olym:provision single-account contract alone', function () {
    $this->artisan('olym:provision', ['--country' => 'MYS', '--perms' => 'grader'])->assertExitCode(0);
    $user = User::sole();
    expect($user->email)->toBe('mys-10@demo.test')->and($user->ai_disabled)->toBeFalse()
        ->and(TestAccountRequest::sole()->ip_hash)->toBeNull();
});

it('renders a copy button per value and a copy-all button on the credentials', function () {
    generate('MYS')->assertHasNoErrors()
        ->assertSeeHtml('data-copy="'.e(User::whereIn('id', TestAccountRequest::sole()->user_ids)->orderBy('id')->first()->email).'"')
        ->assertSeeHtml('id="copy-all-credentials"')
        ->assertSee('Copy all');
});
