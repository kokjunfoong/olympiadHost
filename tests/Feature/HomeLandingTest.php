<?php

use App\Http\Controllers\HomeController;
use App\Livewire\Tour;
use App\Models\User;
use App\Providers\RouteServiceProvider;
use App\Support\GuestSession;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Livewire\Volt\Volt;

function readonlyGuest(string $email = 'guest@demo.test'): User
{
    $user = User::factory()->readOnly()->create(['email' => $email, 'ai_disabled' => true]);
    config([
        'olym.guest_login' => true,
        'olym.demo_readonly_email' => $email,
        'olym.home' => 'overview',
        'olym.team_generator.enabled' => false,
    ]);

    return $user;
}

it('renders the overview with log in, the pitch and the language picker', function () {
    config(['olym.home' => 'overview', 'olym.team_generator.enabled' => false, 'olym.guest_login' => false]);

    $this->get('/')
        ->assertOk()
        ->assertSee('<title>'.e(config('app.name')).'</title>', false)
        ->assertSee(__('home.pitch'))
        ->assertSee('Sections and questions')
        ->assertSee('Translation per delegation')
        ->assertSee('Leader voting')
        ->assertSee('Grading')
        ->assertSee('Results')
        ->assertSee('Per-delegation permissions')
        ->assertSee('href="'.route('login').'"', false)
        ->assertSee('Log in')
        ->assertSee(route('locale.update'), false)
        ->assertSee('Español')
        ->assertDontSee('Generate test accounts')
        ->assertDontSee('#'.HomeController::TEAM_GENERATOR_ID, false)
        ->assertDontSee('Enter as guest')
        ->assertDontSee('/register');

    config(['olym.registration_open' => true]);
    $this->get('/')->assertSee('href="'.route('register').'"', false);
});

it('translates the overview', function () {
    config(['olym.home' => 'overview']);

    $this->withSession(['locale' => 'fr'])->get('/')
        ->assertOk()
        ->assertSee('Se connecter')
        ->assertSee('Sections et questions')
        ->assertDontSee('Sections and questions');
});

it('shows the generator button only while the generator is enabled, linking to its section', function () {
    config(['olym.home' => 'overview', 'olym.team_generator.enabled' => false, 'olym.guest_login' => false]);
    $this->get('/')->assertDontSee('Generate test accounts');
    $this->get('/login')->assertDontSee('id="'.HomeController::TEAM_GENERATOR_ID.'"', false);

    config(['olym.team_generator.enabled' => true]);
    $this->get('/')
        ->assertSee('Generate test accounts')
        ->assertSee('href="'.route('login').'#'.HomeController::TEAM_GENERATOR_ID.'"', false);
    $this->get('/login')->assertSee('id="'.HomeController::TEAM_GENERATOR_ID.'"', false);
});

it('shows the guest button only while guest login is on and the account is one read-only user', function () {
    config(['olym.home' => 'overview', 'olym.guest_login' => false, 'olym.demo_readonly_email' => 'guest@demo.test']);
    User::factory()->readOnly()->create(['email' => 'guest@demo.test', 'ai_disabled' => true]);
    $this->get('/')->assertDontSee('Enter as guest');

    config(['olym.guest_login' => true, 'olym.demo_readonly_email' => '']);
    $this->get('/')->assertDontSee('Enter as guest');

    config(['olym.demo_readonly_email' => 'missing@demo.test']);
    $this->get('/')->assertDontSee('Enter as guest');

    $writer = User::factory()->withoutRole()->create(['email' => 'writer@demo.test']);
    $writer->grantRole('grader');
    config(['olym.demo_readonly_email' => 'writer@demo.test']);
    expect($writer->fresh()->isReadOnly())->toBeFalse();
    $this->get('/')->assertDontSee('Enter as guest');

    config(['olym.demo_readonly_email' => 'guest@demo.test']);
    $this->get('/')
        ->assertSee('Enter as guest')
        ->assertSee('action="'.route('guest.login').'"', false);
});

it('sends guests to the login page when the home is login, and signed-in users to their landing in both modes', function () {
    $user = User::factory()->readOnly()->create();

    config(['olym.home' => 'login', 'olym.landing' => 'showcase']);
    $this->get('/')->assertRedirect(route('login'));
    $this->actingAs($user)->get('/')->assertRedirect(RouteServiceProvider::home());

    auth()->logout();
    config(['olym.home' => 'overview', 'olym.landing' => 'dashboard']);
    $this->get('/')->assertOk()->assertSee('Log in');
    $this->actingAs($user)->get('/')->assertRedirect('/dashboard');

    config(['olym.home' => 'login']);
    $this->actingAs($user)->get('/')->assertRedirect('/dashboard');
});

it('returns 404 and does not log in when guest login is off, the user is missing, not read-only, expired or ambiguous', function () {
    config(['olym.guest_login' => false, 'olym.demo_readonly_email' => 'guest@demo.test']);
    $user = User::factory()->readOnly()->create(['email' => 'guest@demo.test', 'ai_disabled' => true]);
    $this->post(route('guest.login'))->assertNotFound();
    $this->assertGuest();

    config(['olym.guest_login' => true, 'olym.demo_readonly_email' => 'missing@demo.test']);
    $this->post(route('guest.login'))->assertNotFound();
    $this->assertGuest();

    config(['olym.demo_readonly_email' => '   ']);
    $this->post(route('guest.login'))->assertNotFound();

    config(['olym.demo_readonly_email' => "' OR 1=1 --"]);
    $this->post(route('guest.login'))->assertNotFound();
    $this->assertGuest();

    $writer = User::factory()->withoutRole()->create(['email' => 'writer@demo.test']);
    $writer->grantRole('grader');
    config(['olym.demo_readonly_email' => 'Writer@Demo.Test']);
    $this->post(route('guest.login'))->assertNotFound();
    $this->assertGuest();
    expect(Auth::check())->toBeFalse();

    $user->forceFill(['expires_at' => now()->subMinute()])->save();
    config(['olym.demo_readonly_email' => 'guest@demo.test']);
    $this->post(route('guest.login'))->assertNotFound();
    $this->assertGuest();

    $user->forceFill(['expires_at' => now()])->save();
    $this->post(route('guest.login'))->assertNotFound();
    $this->assertGuest();

    $ambiguous = false;
    try {
        User::factory()->readOnly()->create(['email' => 'Guest@Demo.Test', 'ai_disabled' => true]);
        $ambiguous = true;
    } catch (UniqueConstraintViolationException) {
        expect(User::query()->whereRaw('lower(email) = ?', ['guest@demo.test'])->count())->toBe(1);
    }
    if ($ambiguous) {
        $user->forceFill(['expires_at' => null])->save();
        $this->post(route('guest.login'))->assertNotFound();
        $this->assertGuest();
    }
});

it('logs in the read-only account without remember-me and redirects to the landing', function () {
    $user = readonlyGuest();
    $this->get('/');
    $before = session()->getId();

    $response = $this->post(route('guest.login'));
    $response->assertRedirect(RouteServiceProvider::home());
    $this->assertAuthenticatedAs($user);
    expect(session()->getId())->not->toBe($before)
        ->and(collect($response->headers->getCookies())->contains(
            fn ($cookie) => str_starts_with($cookie->getName(), 'remember_')
        ))->toBeFalse();

    $user->forceFill(['expires_at' => now()->addHour()])->save();
    auth()->logout();
    $this->post(route('guest.login'))->assertRedirect('/showcase');
    $this->assertAuthenticatedAs($user);

    auth()->logout();
    config(['olym.landing' => 'dashboard']);
    $this->post(route('guest.login'))->assertRedirect('/dashboard');
    $this->assertAuthenticatedAs($user);
});

it('matches the configured email regardless of case', function () {
    $user = User::factory()->readOnly()->create(['email' => 'guest@demo.test', 'ai_disabled' => true]);
    config([
        'olym.guest_login' => true,
        'olym.demo_readonly_email' => 'Guest@Demo.Test',
        'olym.landing' => 'showcase',
    ]);

    $this->get('/')->assertSee('Enter as guest');
    $this->post(route('guest.login'))->assertRedirect('/showcase');
    $this->assertAuthenticatedAs($user);
});

it('throttles the guest route on the eleventh call', function () {
    config(['olym.guest_login' => false]);

    for ($i = 0; $i < 10; $i++) {
        $this->post(route('guest.login'))->assertNotFound();
    }

    $this->post(route('guest.login'))->assertStatus(429);
    $this->assertGuest();
});

it('still refuses writes and the profile password update after a guest login', function () {
    $user = readonlyGuest();
    $hash = $user->password;

    $this->post(route('guest.login'))->assertRedirect('/showcase');
    $this->assertAuthenticatedAs($user);

    $this->post(route('sections.store'), ['name' => 'Nope'])->assertForbidden();

    Volt::actingAs($user)
        ->test('profile.update-password-form')
        ->set('current_password', 'password')
        ->set('password', 'New-password-1')
        ->set('password_confirmation', 'New-password-1')
        ->call('updatePassword')
        ->assertForbidden();

    expect($user->fresh()->password)->toBe($hash);
    $this->assertAuthenticatedAs($user);
});

it('does not switch a signed-in user through the guest route', function () {
    $guest = readonlyGuest();
    $other = User::factory()->readOnly()->create(['email' => 'other@demo.test']);

    $this->actingAs($other)->post(route('guest.login'))->assertForbidden();
    $this->assertAuthenticatedAs($other);

    $host = User::factory()->withoutRole()->create();
    $host->grantRole('grader');
    $this->actingAs($host)->post(route('guest.login'))->assertRedirect(RouteServiceProvider::home());
    $this->assertAuthenticatedAs($host);
    expect($guest->is($host))->toBeFalse();
});

it('refuses a read-only guest account that still has AI on', function () {
    $user = readonlyGuest();
    $user->forceFill(['ai_disabled' => false])->save();

    $this->get('/')->assertDontSee('Enter as guest');
    $this->post(route('guest.login'))->assertNotFound();
    $this->assertGuest();
});

it('keeps each guest visitor\'s language in their own session, not on the shared account', function () {
    $user = readonlyGuest();

    $this->post(route('guest.login'));
    $this->post(route('locale.update'), ['locale' => 'zh_CN']);
    expect($user->fresh()->locale)->toBeNull();
    Auth::logout();
    $this->flushSession();

    $this->post(route('locale.update'), ['locale' => 'fr']);
    $this->post(route('guest.login'));
    $this->get(route('showcase'));
    expect(app()->getLocale())->toBe('fr');
});

it('ignores a language saved on the guest account row', function () {
    $user = readonlyGuest();
    $user->forceFill(['locale' => 'zh_CN'])->save();

    $this->post(route('guest.login'));
    $this->get(route('showcase'));
    expect(app()->getLocale())->toBe(config('app.locale'));
});

it('keeps the tour state of a guest in the session, not on the shared account', function () {
    $user = readonlyGuest();
    $this->post(route('guest.login'));

    Livewire\Livewire::test(Tour::class)->call('complete');
    expect($user->fresh()->tour_completed_at)->toBeNull()
        ->and(session(GuestSession::TOUR_DONE))->toBeTrue();
    Livewire\Livewire::test(Tour::class)->assertViewHas('autostart', false);

    Livewire\Livewire::test(Tour::class)->call('restart');
    expect(session(GuestSession::TOUR_DONE))->toBeNull();
});

it('still saves the language and tour on the row of a normal signed-in user', function () {
    $user = User::factory()->readOnly()->create();
    $this->actingAs($user)->post(route('locale.update'), ['locale' => 'fr']);
    Livewire\Livewire::test(Tour::class)->call('complete');

    expect($user->fresh()->locale)->toBe('fr')
        ->and($user->fresh()->tour_completed_at)->not->toBeNull();
});
