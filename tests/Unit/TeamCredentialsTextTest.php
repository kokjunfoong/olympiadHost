<?php

use App\Support\Permissions;
use App\Support\TeamCredentialsText;
use Tests\TestCase;

uses(TestCase::class);

function credentialAccounts(): array
{
    return [
        'login_url' => 'http://localhost/login',
        'country' => 'USA',
        'delegation' => 'USA-12',
        'accounts' => [
            ['username' => 'usa-12-leader', 'email' => 'usa-12-leader@demo.test', 'password' => 'LeaderPass-91-xq', 'roles' => ['leader']],
            ['username' => 'usa-12-grader', 'email' => 'usa-12-grader@demo.test', 'password' => 'GraderPass-82-xq', 'roles' => ['grader']],
            ['username' => 'usa-12-translator', 'email' => 'usa-12-translator@demo.test', 'password' => 'TranslatorPass-73-xq', 'roles' => ['translator']],
            ['username' => 'usa-12-reviewer', 'email' => 'usa-12-reviewer@demo.test', 'password' => 'ReviewerPass-64-xq', 'roles' => [Permissions::label('reviewer')]],
        ],
    ];
}

function credentialBlocks(string $text): array
{
    return preg_split("/\n\n/", rtrim($text, "\n")) ?: [];
}

it('describes each bundle from Permissions and explains delegations, with each password once', function () {
    config(['olym.demo.leader_authoring' => true]);
    $generated = credentialAccounts();
    $text = TeamCredentialsText::render($generated, '2026-12-03 09:00 UTC');

    expect($text)->toStartWith(config('app.name')."\nLog in at: http://localhost/login\nCountry: USA\nDelegation: USA-12\nGenerated: 2026-12-03 09:00 UTC\n")
        ->toContain("\nHow delegations work\n")
        ->toContain('USA-12')
        ->toContain('never for the whole site')
        ->toContain('one vote')
        ->toContain('Read-only means view only')
        ->toContain('deleted after 14 days')
        ->toContain('profile page')
        ->toEndWith("\n\nAI features have a daily limit for these accounts.\nNo recovery email: if you lose these, ask the host.\n");

    $blocks = credentialBlocks($text);
    $delegation = $blocks[1];
    $delegationLines = explode("\n", $delegation);
    expect(count($delegationLines))->toBeGreaterThanOrEqual(6)->toBeLessThanOrEqual(10);

    $sentences = [
        'leader' => __('auth.bundle_leader'),
        'grader' => __('auth.bundle_grader'),
        'translator' => __('auth.bundle_translator'),
        'reviewer' => __('auth.bundle_reviewer'),
    ];
    foreach ($generated['accounts'] as $i => $account) {
        expect(substr_count($text, $account['password']))->toBe(1, $account['password']);
        $block = $blocks[$i + 2];
        $bundle = $i === 3 ? 'reviewer' : $account['roles'][0];
        expect($block)->toContain($sentences[$bundle]);
        $prose = array_values(array_filter(
            explode("\n", $block),
            fn ($line) => ! preg_match('/^(Role|Username|Email|Password): /', $line)
        ));
        expect(count($prose))->toBeGreaterThanOrEqual(2, $bundle)->toBeLessThanOrEqual(4, $bundle);
        $labels = array_map(
            fn ($perm) => __('auth.perm_'.str_replace('-', '_', $perm)),
            Permissions::BUNDLES[$bundle]
        );
        expect($block)->toContain('Can: '.implode(', ', $labels));
    }

    foreach (explode("\n", rtrim($text, "\n")) as $line) {
        expect(mb_strlen($line))->toBeLessThanOrEqual(TeamCredentialsText::MAX_LINE, $line);
    }
});

it('keeps a recovery email in the header and the matching hint, still once per password', function () {
    $generated = credentialAccounts();
    $generated['recovery_email'] = 'jane.doe@example.com';
    $generated['accounts'] = [$generated['accounts'][0]];

    $text = TeamCredentialsText::render($generated, '2026-12-03 09:00 UTC');

    expect($text)->toContain("\nRecovery email: jane.doe@example.com\nGenerated: 2026-12-03 09:00 UTC\n")
        ->toContain('Forgot password? Use the link on the login page; the reset link goes to the recovery email.')
        ->not->toContain('No recovery email')
        ->and(substr_count($text, 'LeaderPass-91-xq'))->toBe(1);
});

it('wraps prose but does not split a long login url or a password', function () {
    $generated = credentialAccounts();
    $generated['login_url'] = 'http://localhost/'.str_repeat('a', 140);
    $generated['accounts'] = [[
        'username' => 'usa-12-leader',
        'email' => 'usa-12-leader@demo.test',
        'password' => 'LeaderPass-91-xq',
        'roles' => ['leader'],
    ]];

    $text = TeamCredentialsText::render($generated, '2026-12-03 09:00 UTC');
    $login = collect(explode("\n", $text))->first(fn ($line) => str_starts_with($line, 'Log in at: '));

    expect($login)->toBe('Log in at: '.$generated['login_url'])
        ->and(substr_count($text, 'LeaderPass-91-xq'))->toBe(1);
    foreach (explode("\n", rtrim($text, "\n")) as $line) {
        if (preg_match('/^(Log in at|Country|Delegation|Generated|Role|Username|Email|Password): /', $line)) {
            continue;
        }
        expect(mb_strlen($line))->toBeLessThanOrEqual(TeamCredentialsText::MAX_LINE, $line);
    }
});

it('translates the delegation section and the bundle sentences', function (string $locale, string $heading) {
    app()->setLocale($locale);
    $text = TeamCredentialsText::render(credentialAccounts(), '2026-12-03 09:00 UTC');

    expect($text)->toContain($heading)->not->toContain('How delegations work');
    foreach (credentialAccounts()['accounts'] as $account) {
        expect(substr_count($text, $account['password']))->toBe(1);
    }
    $field = '/^('.preg_quote(__('auth.log_in_at'), '/').'|'.preg_quote(__('auth.country'), '/').'|'.preg_quote(__('auth.delegation'), '/').'|'.preg_quote(__('auth.generated'), '/').'|'.preg_quote(__('auth.role'), '/').'|'.preg_quote(__('auth.username'), '/').'|'.preg_quote(__('auth.email'), '/').'|'.preg_quote(__('auth.password'), '/').'|'.preg_quote(__('auth.recovery_email'), '/').'): /u';
    foreach (explode("\n", rtrim($text, "\n")) as $line) {
        if (preg_match($field, $line)) {
            continue;
        }
        expect(mb_strlen($line))->toBeLessThanOrEqual(TeamCredentialsText::MAX_LINE, "$locale: $line");
    }
})->with([
    'zh_CN' => ['zh_CN', '代表团如何运作'],
    'ms' => ['ms', 'Cara delegasi berfungsi'],
    'es' => ['es', 'Cómo funcionan las delegaciones'],
    'fr' => ['fr', 'Comment fonctionnent les délégations'],
]);

it('ignores a role that is not a bundle or a permission and does not treat it as a translation key', function () {
    $generated = credentialAccounts();
    $generated['accounts'] = [[
        'username' => 'usa-12-odd',
        'email' => 'usa-12-odd@demo.test',
        'password' => 'OddPass-55-xq',
        'roles' => ['auth.bundle_leader', "leader'; drop table", ''],
    ]];

    $text = TeamCredentialsText::render($generated, '2026-12-03 09:00 UTC');

    expect($text)->toContain(__('auth.bundle_unlisted'))
        ->toContain(__('auth.credentials_ask_host'))
        ->not->toContain(__('auth.bundle_leader'))
        ->and(substr_count($text, 'OddPass-55-xq'))->toBe(1);
});

it('promises question writing to leaders only while leader authoring is on', function (bool $on) {
    config(['olym.demo.leader_authoring' => $on]);
    $text = TeamCredentialsText::render(credentialAccounts());
    $leader = credentialBlocks($text)[2];
    expect($leader)->toContain('usa-12-leader');
    $writes = str_contains($leader, 'write questions');
    $author = str_contains($leader, Permissions::label('author'));

    expect($writes)->toBe($on)->and($author)->toBe($on);
})->with([true, false]);
