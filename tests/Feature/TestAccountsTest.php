<?php

use App\Models\Delegation;
use App\Models\TestAccountRequest;
use App\Models\User;
use App\Support\Permissions;
use App\Support\TestAccountPolicy;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Livewire\Volt\Volt;

beforeEach(function () {
    Permissions::install();
    config(['olym.provision.daily_cap' => 100]);
});

function provision(array $args = []): array
{
    $args = array_merge(['--country' => 'MYS', '--perms' => 'grade,translate', '--json' => true], $args);
    $code = Artisan::call('olym:provision', $args);

    return [$code, json_decode(trim(Artisan::output()), true)];
}

function counts(): array
{
    return [User::count(), Delegation::count(), TestAccountRequest::count(), DB::table('model_has_roles')->count(), DB::table('model_has_permissions')->count()];
}

it('creates a delegation and one account with the JSON contract', function () {
    [$code, $out] = provision(['--requester' => 'a@example.com']);

    expect($code)->toBe(0)
        ->and($out)->toHaveKeys(['delegation', 'accounts', 'expires_at', 'login_url'])
        ->and($out['delegation'])->toBe('MYS-10')
        ->and($out['accounts'])->toHaveCount(1)
        ->and($out['accounts'][0])->toHaveKeys(['email', 'password', 'roles'])
        ->and($out['accounts'][0]['email'])->toBe('mys-10@demo.test')
        ->and(strlen($out['accounts'][0]['password']))->toBeGreaterThanOrEqual(20)
        ->and($out['accounts'][0]['roles'])->toBe(['grade', 'translate'])
        ->and($out['login_url'])->toEndWith('/login');
    expect(now()->addDays(14)->diffInMinutes($out['expires_at'], true))->toBeLessThan(2);
});

it('prints human text without --json and the password only once', function () {
    $this->artisan('olym:provision', ['--country' => 'FRA', '--perms' => 'grader'])
        ->expectsOutputToContain('FRA-10')
        ->assertExitCode(0);
    expect(TestAccountRequest::first()->toJson())->not->toContain('password');
});

it('numbers after existing codes, including gaps', function () {
    Delegation::create(['name' => 'a', 'tag' => 'MYS', 'number' => 10]);
    Delegation::create(['name' => 'b', 'tag' => 'MYS', 'number' => 11]);
    expect(provision()[1]['delegation'])->toBe('MYS-12');

    Delegation::create(['name' => 'c', 'tag' => 'MYS', 'number' => 20]);
    expect(provision(['--requester' => 'x@example.com'])[1]['delegation'])->toBe('MYS-21');
    expect(provision(['--country' => 'deu', '--requester' => 'y@example.com'])[1]['delegation'])->toBe('DEU-10');
});

it('grants only on the new delegation, never globally', function () {
    $other = Delegation::create(['name' => 'b', 'tag' => 'USA', 'number' => 10]);
    [, $out] = provision(['--perms' => 'translator,comment']);
    $user = User::where('email', $out['accounts'][0]['email'])->first();
    $delegation = Delegation::where('code', $out['delegation'])->first();

    expect(array_keys($user->permissionMap()))->toBe([$delegation->id])
        ->and($user->hasPermissionIn('translate', $delegation))->toBeTrue()
        ->and($user->hasPermissionIn('comment', $delegation))->toBeTrue()
        ->and($user->hasPermissionIn('translate', $other))->toBeFalse()
        ->and($user->hasPermissionIn('grade', $delegation))->toBeFalse()
        ->and($user->isGloballyGranted('view'))->toBeFalse();
});

it('adds view when only a non-view permission is requested', function () {
    [, $out] = provision(['--perms' => 'comment']);
    $user = User::where('email', $out['accounts'][0]['email'])->first();
    expect($user->hasPermissionIn('view', Delegation::where('code', $out['delegation'])->first()))->toBeTrue();
});

it('rejects bad input with a non-zero exit and no database change', function (array $args) {
    $before = counts();
    [$code, $out] = provision($args);

    expect($code)->toBe(2)->and($out)->toHaveKey('error')
        ->and(counts())->toBe($before);
})->with([
    'unknown country' => [['--country' => 'XXX']],
    'two letter' => [['--country' => 'US']],
    'empty country' => [['--country' => '']],
    'sql in country' => [['--country' => "USA'; DROP TABLE users;--"]],
    'newline country' => [['--country' => "USA\nUSA"]],
    'unknown perm' => [['--perms' => 'grade,fly']],
    'empty perms' => [['--perms' => '']],
    'only commas' => [['--perms' => ',,']],
    'injection perm' => [['--perms' => "grade'; DELETE FROM users;--"]],
    'long perm' => [['--perms' => str_repeat('a', 5000)]],
    'too many perms' => [['--perms' => 'read-only,translator,grader,voter,participant,examiner,leader,delegation-full,view,translate,comment,vote,grade']],
    'bad requester' => [['--requester' => 'not an email']],
    'header injection requester' => [['--requester' => "a@example.com\nBcc: b@example.com"]],
]);

it('refuses forbidden permissions and bundles by default', function (string $perms) {
    $before = counts();
    [$code] = provision(['--perms' => $perms]);
    expect($code)->toBe(2)->and(counts())->toBe($before);
})->with(['host', 'admin', 'manage-users', 'manage-exam', 'set-questions', 'grade,HOST', 'translator, admin']);

it('lets the owner config allow a refused permission', function () {
    config(['olym.provision.allow' => ['manage-exam']]);
    expect(provision(['--perms' => 'manage-exam'])[0])->toBe(0);
    expect(provision(['--perms' => 'admin', '--requester' => 'z@example.com'])[0])->toBe(2);
});

it('limits one request per requester, ignoring case and plus aliases', function () {
    expect(provision(['--requester' => 'Bob@Example.com'])[0])->toBe(0);
    $before = counts();
    foreach (['bob@example.com', 'bob+two@example.com', 'BOB@EXAMPLE.COM'] as $r) {
        expect(provision(['--requester' => $r])[0])->toBe(3);
    }
    expect(counts())->toBe($before);
    expect(provision(['--requester' => 'other@example.com'])[0])->toBe(0);

    $this->travel(8)->days();
    expect(provision(['--requester' => 'bob@example.com'])[0])->toBe(0);
});

it('enforces the global daily cap', function () {
    config(['olym.provision.daily_cap' => 2]);
    expect(provision(['--requester' => 'a@example.com'])[0])->toBe(0);
    expect(provision(['--requester' => 'b@example.com'])[0])->toBe(0);
    expect(provision(['--requester' => 'c@example.com'])[0])->toBe(4);
    $this->travel(25)->hours();
    expect(provision(['--requester' => 'c@example.com'])[0])->toBe(0);
});

it('expires accounts, grants and delegations and blocks expired logins', function () {
    [, $out] = provision();
    $email = $out['accounts'][0]['email'];
    $password = $out['accounts'][0]['password'];
    $user = User::where('email', $email)->first();
    $keep = User::factory()->create();
    $keep->grantRole('read-only');
    $delegation = Delegation::where('code', $out['delegation'])->first();

    Volt::test('pages.auth.login')->set('form.login', $email)->set('form.password', $password)->call('login')->assertHasNoErrors();
    auth()->logout();

    $this->travel(15)->days();
    Volt::test('pages.auth.login')->set('form.login', $email)->set('form.password', $password)->call('login')->assertHasErrors('form.login');
    $this->assertGuest();

    $this->artisan('olym:expire-test-accounts')->assertExitCode(0);

    expect(User::find($user->id))->toBeNull()
        ->and(Delegation::find($delegation->id))->toBeNull()
        ->and(DB::table('model_has_roles')->where('model_id', $user->id)->count())->toBe(0)
        ->and(DB::table('model_has_permissions')->where('model_id', $user->id)->count())->toBe(0)
        ->and(DB::table('model_has_roles')->where('team_id', $delegation->id)->count())->toBe(0)
        ->and(User::find($keep->id))->not->toBeNull()
        ->and($keep->fresh()->isGloballyGranted('view'))->toBeTrue();
});

it('does not expire unexpired accounts', function () {
    provision();
    $this->artisan('olym:expire-test-accounts')->assertExitCode(0);
    expect(User::count())->toBe(1)->and(Delegation::count())->toBe(1);
});

it('records an audit row without passwords', function () {
    [, $out] = provision(['--requester' => 'a@example.com']);
    $row = TestAccountRequest::first();
    expect($row->requester)->toBe('a@example.com')
        ->and($row->country)->toBe('MYS')
        ->and($row->permissions)->toBe(['grade', 'translate'])
        ->and($row->delegation_code)->toBe('MYS-10')
        ->and($row->user_ids)->toHaveCount(1)
        ->and(json_encode($row->getAttributes()))->not->toContain($out['accounts'][0]['password']);
});

it('has a description for every bundle and permission', function () {
    foreach (array_merge(array_keys(TestAccountPolicy::bundles()), TestAccountPolicy::permissions()) as $name) {
        expect(TestAccountPolicy::DESCRIPTIONS)->toHaveKey($name);
    }
});

it('shows the request note on the login page only when configured', function () {
    config(['olym.request_email' => null]);
    $this->get('/login')->assertOk()->assertDontSee('Request Test Account');

    config(['olym.request_email' => 'tests@example.org', 'olym.demo_readonly_email' => 'readonly@demo.test']);
    $page = $this->get('/login')->assertOk()->assertSee('Request Test Account')->assertSee('tests@example.org')->assertSee('readonly@demo.test');
    foreach (array_keys(TestAccountPolicy::bundles()) as $bundle) {
        $page->assertSee($bundle);
    }
    foreach (['host', 'manage-users', 'set-questions', 'manage-exam'] as $hidden) {
        $page->assertDontSee("<code>$hidden</code>", false);
    }

    config(['olym.demo_readonly_email' => null]);
    $this->get('/login')->assertDontSee('read-only demo');
});

it('refuses vote and voter as requested items: the vote comes only with the leader bundle', function () {
    foreach (['vote', 'voter', 'translator,vote'] as $perms) {
        [$code] = provision(['--perms' => $perms]);
        expect($code)->not->toBe(0);
    }
    expect(User::count())->toBe(0);

    [, $out] = provision(['--perms' => 'leader']);
    $user = User::where('email', $out['accounts'][0]['email'])->first();
    expect($user->votingDelegationId())->toBe(Delegation::where('code', $out['delegation'])->value('id'));
});
