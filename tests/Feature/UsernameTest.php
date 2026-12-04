<?php

use App\Enums\Role;
use App\Models\TestAccountRequest;
use App\Models\User;
use App\Providers\RouteServiceProvider;
use App\Support\Permissions;
use App\Support\Showcase\DemoLogins;
use App\Support\TestAccountProvisioner;
use App\Support\Username;
use Database\Seeders\DemoSeeder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Livewire\Volt\Volt;

function loginAs(string $login, string $password = 'password')
{
    return Volt::test('pages.auth.login')->set('form.login', $login)->set('form.password', $password)->call('login');
}

it('logs in by email and by username, ignoring case', function (string $login) {
    User::factory()->create(['email' => 'ada@example.test', 'username' => 'ada.l']);

    loginAs($login)->assertHasNoErrors()->assertRedirect(RouteServiceProvider::home());
    $this->assertAuthenticated();
})->with(['email' => 'ada@example.test', 'username' => 'ada.l', 'mixed-case username' => 'Ada.L', 'mixed-case email' => 'ADA@Example.test', 'padded' => '  ada.l ']);

it('gives one generic message for a wrong password and an unknown login', function (string $login, string $password) {
    User::factory()->create(['email' => 'ada@example.test', 'username' => 'ada']);

    loginAs($login, $password)->assertHasErrors(['form.login'])->assertSee(trans('auth.failed'));
    $this->assertGuest();
})->with([
    'username, wrong password' => ['ada', 'wrong'],
    'email, wrong password' => ['ada@example.test', 'wrong'],
    'unknown username' => ['nobody', 'password'],
    'unknown email' => ['nobody@example.test', 'password'],
    'username typed with @' => ['ada@', 'password'],
]);

it('never logs in an expired account by username', function () {
    $user = User::factory()->create(['username' => 'old-one']);
    $user->forceFill(['expires_at' => now()->subMinute()])->save();

    loginAs('old-one')->assertHasErrors(['form.login']);
    $this->assertGuest();
});

it('throttles per account, whichever case or spelling is typed', function () {
    User::factory()->create(['username' => 'ada', 'email' => 'ada@example.test']);
    User::factory()->create(['username' => 'bob', 'email' => 'bob@example.test']);
    foreach (['ada', 'ADA', 'ada@example.test', 'Ada@Example.test', 'aDa'] as $typed) {
        loginAs($typed, 'wrong');
    }

    loginAs('ada')->assertHasErrors(['form.login'])->assertSee('Too many login attempts');
    loginAs('ada@example.test')->assertHasErrors(['form.login'])->assertSee('Too many login attempts');
    $this->assertGuest();
    // Another account from the same address is not locked.
    loginAs('bob')->assertHasNoErrors();
});

it('throttles one address after 20 failed attempts over any logins', function () {
    User::factory()->create(['username' => 'ada', 'email' => 'ada@example.test']);
    foreach (range(1, 20) as $i) {
        loginAs("nobody-$i", 'wrong')->assertDontSee('Too many login attempts');
    }

    loginAs('ada')->assertHasErrors(['form.login'])->assertSee('Too many login attempts');
    $this->assertGuest();
});

it('derives a free username from the email when none is given', function () {
    $a = User::factory()->create(['email' => 'J.Doe+test@example.test']);
    $b = User::factory()->create(['email' => 'j.doe+test@other.test']);
    $c = User::factory()->create(['email' => 'x@example.test']);

    expect($a->username)->toBe('j.doe-test')->and($b->username)->toBe('j.doe-test-2')->and($c->username)->toBe('x-user');
});

it('validates usernames with one rule', function (string $value, bool $ok) {
    User::factory()->create(['username' => 'taken.name']);
    $validator = validator(['u' => Username::normalize($value)], ['u' => Username::rules(required: true)]);

    expect($validator->passes())->toBe($ok);
    // Not normalised: a trailing newline or upper case is refused by the pattern itself.
    expect(validator(['u' => "abc\n"], ['u' => Username::rules()])->passes())->toBeFalse()
        ->and(validator(['u' => 'Abc'], ['u' => Username::rules()])->passes())->toBeFalse();
})->with([
    ['good.name_1-x', true],
    ['abc', true],
    ['ab', false],
    [str_repeat('a', 51), false],
    [str_repeat('a', 50), true],
    ['a@b', false],
    ['@abc', false],
    ['.abc', false],
    ['-abc', false],
    ['with space', false],
    ['ünïcode', false],
    ["abc\n", true],
    ['taken.name', false],
    ['TAKEN.NAME', false],
    ["abc'; drop table users; --", false],
]);

it('lets the host create a user with a username or a derived one, refusing @ and case-insensitive duplicates', function () {
    Permissions::install();
    $host = User::factory()->create(['role_id' => (string) Role::Host->value]);
    $base = ['name' => 'N', 'password' => 'Sup3rSecretPw', 'team' => 'LND', 'role_id' => '3'];

    $this->actingAs($host)->post(route('users.store'), $base + ['email' => 'one@x.test', 'username' => 'Lead.One'])->assertSessionHasNoErrors();
    $this->actingAs($host)->post(route('users.store'), $base + ['email' => 'two@x.test'])->assertSessionHasNoErrors();
    $this->actingAs($host)->post(route('users.store'), $base + ['email' => 'three@x.test', 'username' => 'LEAD.ONE'])->assertSessionHasErrors('username');
    $this->actingAs($host)->post(route('users.store'), $base + ['email' => 'four@x.test', 'username' => 'a@b.c'])->assertSessionHasErrors('username');

    expect(User::where('email', 'one@x.test')->value('username'))->toBe('lead.one')
        ->and(User::where('email', 'two@x.test')->value('username'))->toBe('two')
        ->and(User::where('email', 'three@x.test')->exists())->toBeFalse();
    $this->actingAs($host)->get(route('users.index'))->assertSee('lead.one');
});

it('edits the username on the profile with the same rule', function () {
    $user = User::factory()->create(['username' => 'me.now']);
    User::factory()->create(['username' => 'other']);
    $this->actingAs($user);

    Volt::test('profile.update-profile-information-form')->assertSet('username', 'me.now')
        ->set('username', 'x@y')->call('updateProfileInformation')->assertHasErrors('username');
    Volt::test('profile.update-profile-information-form')->set('username', 'OTHER')->call('updateProfileInformation')->assertHasErrors('username');
    Volt::test('profile.update-profile-information-form')->set('username', '')->call('updateProfileInformation')->assertHasErrors('username');
    Volt::test('profile.update-profile-information-form')->set('username', 'Me.Later')->call('updateProfileInformation')->assertHasNoErrors();

    expect($user->fresh()->username)->toBe('me.later');
    $this->get('/profile')->assertSee('me.later');
});

it('takes an optional username at registration', function () {
    config(['olym.registration_open' => true]);
    $fields = ['name' => 'R', 'password' => 'password', 'password_confirmation' => 'password'];

    $test = Volt::test('pages.auth.register');
    foreach ($fields + ['email' => 'reg.one@x.test', 'username' => 'Chosen'] as $k => $v) {
        $test->set($k, $v);
    }
    $test->call('register')->assertHasNoErrors();
    auth()->logout();

    $test = Volt::test('pages.auth.register');
    foreach ($fields + ['email' => 'reg.two@x.test'] as $k => $v) {
        $test->set($k, $v);
    }
    $test->call('register')->assertHasNoErrors();

    expect(User::where('email', 'reg.one@x.test')->value('username'))->toBe('chosen')
        ->and(User::where('email', 'reg.two@x.test')->value('username'))->toBe('reg.two');
});

it('gives generated and provisioned accounts their address before @ as username', function () {
    Permissions::install();
    config(['olym.provision.daily_cap' => 100]);
    // Someone already holds the username of the next leader: the number is skipped.
    User::factory()->create(['email' => 'squatter@elsewhere.test', 'username' => 'mys-10-leader']);

    $team = app(TestAccountProvisioner::class)->generateTeam('MYS', '10.0.0.1');
    $single = app(TestAccountProvisioner::class)->provision('FRA', 'view', null);

    expect($team['delegation'])->toBe('MYS-11')
        ->and(array_column($team['accounts'], 'username'))->toBe(['mys-11-leader', 'mys-11-grader', 'mys-11-translator', 'mys-11-reviewer'])
        ->and($single['accounts'][0]['username'])->toBe(strtolower($single['delegation']))
        ->and(User::where('username', 'mys-11-grader')->value('email'))->toBe($team['accounts'][1]['email']);
});

it('sets the fixed demo usernames and derives the seeder ones', function () {
    Permissions::install();
    (new DemoSeeder)->run();
    $rows = DemoLogins::ensure();

    expect(array_column($rows, 0))->toBe(['host', 'admin', 'readonly', 'leader.usa11', 'grader.usa10', 'translator.usa10', 'reviewer.usa10'])
        ->and(User::where('email', 'full.usa10@demo.test')->value('username'))->toBe('full.usa10');
    loginAs('host')->assertHasNoErrors();
});

it('shows usernames and a download of the same plain text in the generator panel, and a generated username logs in', function () {
    Permissions::install();
    RateLimiter::clear('team-generator:'.sha1('127.0.0.1'));
    config(['olym.team_generator.enabled' => true, 'olym.team_generator.per_ip_per_day' => 1, 'olym.provision.daily_cap' => 100]);

    $html = Volt::test('pages.auth.login')->set('teamCountry', 'MYS')->call('generateTeam')->assertHasNoErrors()->html();
    $users = User::whereIn('id', TestAccountRequest::sole()->user_ids)->orderBy('id')->get();
    $code = TestAccountRequest::sole()->delegation_code;

    expect(preg_match('#<pre id="team-credentials-text" hidden>(.*?)</pre>#s', $html, $m))->toBe(1);
    $text = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5);
    preg_match_all('/^Password: (\S+)$/m', $text, $passwords);

    expect($html)->toContain('data-download-text="team-credentials-text"')
        ->toContain('data-filename="olymproject-'.$code.'-accounts.txt"')
        ->toContain('data-copy="'.e($text).'"')
        ->and($text)->toStartWith(config('app.name')."\nLog in at: ".route('login')."\nCountry: MYS\nDelegation: $code\nGenerated: ")
        ->toEndWith("\n\nAI features have a daily limit for these accounts.\nNo recovery email: if you lose these, ask the host.\n")
        ->and($passwords[1])->toHaveCount(4)
        ->and(substr_count($text, 'Username: '))->toBe(4)
        ->and(substr_count($text, 'Role: '))->toBe(4)
        ->and($text)->toContain('Role: Reviewer — organising team, not part of the delegation');
    foreach ($users as $user) {
        expect($html)->toContain('data-copy="'.e($user->username).'"')
            ->and($text)->toContain("Username: {$user->username}\nEmail: {$user->email}\nPassword: ");
    }
    // Only those lines: no ids, hashes or expiry in the file.
    $lines = array_values(array_filter(explode("\n", $text), fn ($l) => $l !== ''));
    $prose = array_values(array_filter($lines, fn ($l) => ! preg_match('/^(Log in at|Country|Delegation|Generated|Role|Username|Email|Password): /', $l)));
    expect($prose[0])->toBe(config('app.name'))
        ->and($prose)->toContain('How delegations work', 'AI features have a daily limit for these accounts.')
        ->and($prose[array_key_last($prose)])->toBe('No recovery email: if you lose these, ask the host.');
    foreach ($lines as $line) {
        expect($line)->not->toContain('$2y$')->not->toContain('expires_at');
    }

    loginAs($users[0]->username, $passwords[1][0])->assertHasNoErrors();
    $this->assertAuthenticatedAs($users[0]);
});

it('backfills usernames from the email, de-duplicated, and rolls back cleanly', function () {
    $migration = require database_path('migrations/2026_12_11_000000_add_username_to_users.php');
    $migration->down();
    expect(Schema::hasColumn('users', 'username'))->toBeFalse();

    foreach (['ann@a.test', 'Ann@b.test', 'ann@c.test', 'Bo Ba!@d.test', 'ann-2@e.test', '__@f.test'] as $i => $email) {
        DB::table('users')->insert(['name' => "U$i", 'email' => $email, 'password' => 'x', 'created_at' => now(), 'updated_at' => now()]);
    }
    $migration->up();

    expect(DB::table('users')->orderBy('id')->pluck('username')->all())->toBe(['ann', 'ann-2', 'ann-3', 'bo-ba', 'ann-2-2', 'user']);
    expect(fn () => DB::table('users')->insert(['name' => 'dup', 'email' => 'z@z.test', 'username' => 'ann', 'password' => 'x']))
        ->toThrow(UniqueConstraintViolationException::class);

    $migration->down();
    expect(Schema::hasColumn('users', 'username'))->toBeFalse();
    $migration->up();
    expect(Schema::hasColumn('users', 'username'))->toBeTrue();
});
