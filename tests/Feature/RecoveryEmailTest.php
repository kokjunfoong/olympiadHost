<?php

use App\Enums\Role;
use App\Models\TestAccountRequest;
use App\Models\User;
use App\Support\Permissions;
use App\Support\ProvisionException;
use App\Support\RecoveryEmail;
use App\Support\TestAccountProvisioner;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Volt\Volt;

const RECOVERY_GENERIC = 'If that account exists and has a reachable email, a reset link has been sent.';

beforeEach(function () {
    Permissions::install();
    RateLimiter::clear('team-generator:'.sha1('127.0.0.1'));
    RateLimiter::clear('forgot-password:'.sha1('127.0.0.1'));
    config(['olym.team_generator.enabled' => true, 'olym.team_generator.per_ip_per_day' => 1, 'olym.provision.daily_cap' => 100]);
});

function recoveryTeam(?string $recovery, string $country = 'MYS')
{
    $test = Volt::test('pages.auth.login')->set('teamCountry', $country);
    if ($recovery !== null) {
        $test->set('teamRecoveryEmail', $recovery);
    }

    return $test->call('generateTeam');
}

/** @return Collection<int, User> */
function recoveryTeamUsers()
{
    return User::whereIn('id', TestAccountRequest::latest('id')->first()->user_ids)->orderBy('id')->get();
}

function forgot(string $login)
{
    return Volt::test('pages.auth.forgot-password')->set('email', $login)->call('sendPasswordResetLink');
}

it('stores the lower-cased recovery email on all three generated accounts and shows it with the hint', function () {
    $page = recoveryTeam('  Jane.Doe@Example.COM ')->assertHasNoErrors()
        ->assertSee('Recovery email')
        ->assertSee('jane.doe@example.com')
        ->assertSee('the reset link goes to the recovery email')
        ->assertDontSee('No recovery email');

    $users = recoveryTeamUsers();
    expect($users)->toHaveCount(4)
        ->and($users->pluck('recovery_email')->unique()->all())->toBe(['jane.doe@example.com'])
        ->and($users->every(fn ($u) => str_ends_with($u->email, '@demo.test')))->toBeTrue();

    // The Copy all / Download .txt block carries the same line and hint.
    preg_match('#<pre id="team-credentials-text" hidden>(.*?)</pre>#s', $page->html(), $m);
    $txt = html_entity_decode($m[1] ?? '', ENT_QUOTES);
    expect($txt)->toContain("\nRecovery email: jane.doe@example.com\n")
        ->toContain('Forgot password? Use the link on the login page; the reset link goes to the recovery email.');
});

it('generates without a recovery email and says to ask the host', function () {
    $page = recoveryTeam(null)->assertHasNoErrors()
        ->assertSee('No recovery email: if you lose these, ask the host.')
        ->assertDontSee('the reset link goes to the recovery email');

    expect(recoveryTeamUsers()->pluck('recovery_email')->unique()->all())->toBe([null]);
    preg_match('#<pre id="team-credentials-text" hidden>(.*?)</pre>#s', $page->html(), $m);
    expect(html_entity_decode($m[1] ?? '', ENT_QUOTES))->not->toContain('Recovery email:')->toContain('No recovery email');
});

it('refuses an invalid or test-domain recovery email and creates nothing', function (string $value) {
    recoveryTeam($value)->assertHasErrors('teamRecoveryEmail');
    expect(TestAccountRequest::count())->toBe(0)->and(User::count())->toBe(0);
})->with([
    'not an email' => ['not-an-email'],
    'test domain' => ['someone@demo.test'],
    'test domain upper case' => ['Someone@DEMO.TEST'],
    'test subdomain' => ['a@mail.demo.test'],
    'too long' => [str_repeat('a', 64).'@'.str_repeat('b', 63).'.'.str_repeat('c', 63).'.'.str_repeat('d', 60).'.com'],
    'header injection' => ["a@example.com\r\nBcc: x@evil.com"],
    'two addresses' => ['a@example.com,b@example.com'],
]);

it('follows OLYM_TEST_ACCOUNT_DOMAIN for the refused domain', function () {
    config(['olym.provision.account_domain' => 'olym.invalid']);
    recoveryTeam('x@olym.invalid')->assertHasErrors('teamRecoveryEmail');
    expect(RecoveryEmail::inTestDomain('x@demo.test'))->toBeFalse();
});

it('re-checks the recovery email in the provisioner', function () {
    expect(fn () => app(TestAccountProvisioner::class)->generateTeam('MYS', '10.0.0.1', 'x@demo.test'))
        ->toThrow(ProvisionException::class);
    expect(User::count())->toBe(0);
});

it('masks the recovery email on the host users list and nowhere else shows it', function () {
    recoveryTeam('jane.doe@example.com')->assertHasNoErrors();
    $host = User::factory()->create(['role_id' => (string) Role::Host->value]);

    $this->actingAs($host)->get(route('users.index'))->assertOk()
        ->assertSee('j***@example.com')
        ->assertDontSee('jane.doe@example.com');

    $leader = recoveryTeamUsers()->first();
    expect($leader->toArray())->not->toHaveKey('recovery_email');
    $this->actingAs($leader)->get(route('profile'))->assertOk()->assertDontSee('jane.doe@example.com');
    expect(RecoveryEmail::mask('jane@gmail.com'))->toBe('j***@gmail.com')->and(RecoveryEmail::mask(null))->toBeNull();
});

it('sends a generated account reset link to the recovery email, by username or by email', function (string $which) {
    Notification::fake();
    recoveryTeam('jane.doe@example.com')->assertHasNoErrors();
    $leader = recoveryTeamUsers()->first();

    forgot($which === 'username' ? strtoupper($leader->username) : strtoupper($leader->email))
        ->assertHasNoErrors()->assertSee(RECOVERY_GENERIC);

    Notification::assertSentTo($leader, ResetPassword::class, function ($notification, $channels, $notifiable) {
        $to = $notifiable->routeNotificationFor('mail', $notification);

        return $channels === ['mail'] && $to === 'jane.doe@example.com' && ! str_ends_with($to, '@demo.test');
    });
    Notification::assertCount(1);
})->with(['username', 'email']);

it('still mails a normal account at its own email', function () {
    Notification::fake();
    $user = User::factory()->create(['email' => 'pat@school.example']);

    forgot($user->username)->assertSee(RECOVERY_GENERIC);

    Notification::assertSentTo($user, ResetPassword::class, fn ($n, $c, $notifiable) => $notifiable->routeNotificationFor('mail', $n) === 'pat@school.example');
    // Other mail is not redirected to a recovery email.
    $user->forceFill(['recovery_email' => 'other@example.com'])->save();
    expect($user->routeNotificationFor('mail', new VerifyEmail))->toBe('pat@school.example');
});

it('answers an unknown login, an expired account and a generated account without recovery email the same, sending nothing', function () {
    Notification::fake();
    recoveryTeam(null)->assertHasNoErrors();
    $leader = recoveryTeamUsers()->first();
    $expired = User::factory()->create(['email' => 'old@school.example']);
    $expired->forceFill(['expires_at' => now()->subDay()])->save();

    foreach (['nobody-here', 'nobody@nowhere.example', $leader->username, $leader->email, 'old@school.example'] as $login) {
        forgot($login)->assertHasNoErrors()->assertSee(RECOVERY_GENERIC);
    }

    Notification::assertNothingSent();
    expect(DB::table('password_reset_tokens')->count())->toBe(0);
});

it('keeps the broker throttle per account and adds a per-IP limit', function () {
    Notification::fake();
    $user = User::factory()->create();

    forgot($user->email);
    forgot($user->email)->assertHasNoErrors()->assertSee(RECOVERY_GENERIC);
    Notification::assertSentToTimes($user, ResetPassword::class, 1);

    forgot('a1');
    forgot('a2');
    forgot('a3');
    forgot('a4')->assertHasErrors('email')->assertSee('Too many attempts');
    Notification::assertSentToTimes($user, ResetPassword::class, 1);
});

it('resets a generated account from the mailed link and logs in by username with the new password', function () {
    Notification::fake();
    recoveryTeam('jane.doe@example.com')->assertHasNoErrors();
    $leader = recoveryTeamUsers()->first();

    forgot($leader->username);

    $notification = null;
    Notification::assertSentTo($leader, ResetPassword::class, function ($n) use (&$notification) {
        $notification = $n;

        return true;
    });

    $mail = $notification->toMail($leader);
    expect($mail->actionUrl)->toContain('email='.urlencode($leader->email))
        ->and($mail->actionUrl)->not->toContain('jane')
        ->and($mail->subject)->toContain($leader->username)
        ->and(implode(' ', $mail->outroLines))->toContain('If you did not request this, ignore this email');

    // The reset page is opened from that link: its email field comes from the query string.
    parse_str((string) parse_url($mail->actionUrl, PHP_URL_QUERY), $query);
    $this->get($mail->actionUrl)->assertOk()->assertSee($leader->email);

    // The recovery address does not identify the account on the reset form.
    Volt::test('pages.auth.reset-password', ['token' => $notification->token])
        ->set('email', 'jane.doe@example.com')->set('password', 'N3w-Passw0rd!x')->set('password_confirmation', 'N3w-Passw0rd!x')
        ->call('resetPassword')->assertHasErrors('email');

    Volt::test('pages.auth.reset-password', ['token' => $notification->token])
        ->set('email', $query['email'])->set('password', 'N3w-Passw0rd!x')->set('password_confirmation', 'N3w-Passw0rd!x')
        ->call('resetPassword')->assertHasNoErrors()->assertRedirect('/login');

    Auth::logout();
    Volt::test('pages.auth.login')->set('form.login', strtoupper($leader->username))->set('form.password', 'N3w-Passw0rd!x')
        ->call('login')->assertHasNoErrors();
    expect(Auth::id())->toBe($leader->id);
});

it('sends at most three reset mails a day to one mailbox, however many accounts name it', function () {
    Notification::fake();
    $victim = 'victim@example.org';
    $users = collect(range(1, 5))->map(fn ($i) => User::factory()->create(['recovery_email' => $victim]));

    foreach ($users as $user) {
        RateLimiter::clear('forgot-password:'.sha1('127.0.0.1'));
        forgot($user->username);
    }

    Notification::assertCount(3);
});
