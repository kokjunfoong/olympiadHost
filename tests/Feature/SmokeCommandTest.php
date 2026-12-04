<?php

use App\Models\Question;
use App\Models\Section;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;

const SMOKE_BASE = 'https://smoke.test';

const SMOKE_HEADING = '<section class="mb-6" data-category="preparing"><h2 class="mb-4 text-base font-semibold text-gray-900 dark:text-gray-100">Preparing</h2></section>';

function smokeHome(string $href = '/login', string $action = '/guest'): string
{
    return '<a href="'.$href.'">Log in</a>'
        .'<form method="POST" action="'.$action.'">'
        .'<input type="hidden" name="_token" value="csrf-token-value" autocomplete="off">'
        .'</form>';
}

/**
 * @param  array<string, array{status?: int, body?: string, headers?: array<string, mixed>}>  $pages
 */
function fakePublicSite(array $pages = [], bool $throw = false): void
{
    Http::preventStrayRequests();
    Http::fake(function (Request $request) use ($pages, $throw) {
        if ($throw) {
            throw new ConnectionException('Connection timed out');
        }

        $path = parse_url($request->url(), PHP_URL_PATH);
        $path = is_string($path) && $path !== '' ? $path : '/';
        $method = strtoupper($request->method());
        $key = match (true) {
            $method === 'GET' && $path === '/' => 'home',
            $method === 'GET' && $path === '/login' => 'login',
            $method === 'POST' && $path === '/guest' => 'guest',
            $method === 'GET' && $path === '/showcase' => 'showcase',
            $method === 'GET' && $path === '/dashboard' => 'dashboard',
            $method === 'GET' && str_starts_with($path, '/pdfs/') => 'pdf',
            $method === 'GET' && $path === '/up' => 'up',
            default => null,
        };
        if (! is_string($key)) {
            throw new RuntimeException('Unexpected '.$method.' '.$request->url());
        }

        $page = $pages[$key] ?? [];
        $defaults = smokePage($key);

        return Http::response(
            $page['body'] ?? $defaults['body'],
            $page['status'] ?? $defaults['status'],
            $page['headers'] ?? $defaults['headers'],
        );
    });
}

/**
 * @return array{status: int, body: string, headers: array<string, mixed>}
 */
function smokePage(string $key): array
{
    return match ($key) {
        'home' => [
            'status' => 200,
            'body' => smokeHome(),
            'headers' => ['Set-Cookie' => 'laravel_session=sess-abc; Path=/; HttpOnly'],
        ],
        'login' => ['status' => 200, 'body' => 'login', 'headers' => []],
        'guest' => [
            'status' => 302,
            'body' => '',
            'headers' => [
                'Location' => 'https://smoke.test/showcase',
                'Set-Cookie' => 'laravel_session=after-login; Path=/; HttpOnly',
            ],
        ],
        'showcase' => ['status' => 200, 'body' => SMOKE_HEADING, 'headers' => []],
        'dashboard' => ['status' => 200, 'body' => '<h1>Dashboard</h1>', 'headers' => []],
        'pdf' => ['status' => 302, 'body' => '', 'headers' => ['Location' => 'https://smoke.test/login']],
        'up' => ['status' => 200, 'body' => 'ok', 'headers' => []],
        default => ['status' => 500, 'body' => '', 'headers' => []],
    };
}

function smokePdf(string $path = ''): Question
{
    $section = Section::create(['title' => 'Smoke', 'description' => 'x']);
    $question = Question::create([
        'section_id' => $section->id,
        'title' => 'Smoke question',
        'content' => '<p>q</p>',
    ]);
    $question->forceFill([
        'file_path' => $path !== '' ? $path : 'pdfs/questions/question_'.$question->id.'.pdf',
    ])->save();

    return $question;
}

function runSmoke(int $exit, array $args = []): string
{
    $code = Artisan::call('olym:smoke', array_merge(['base_url' => SMOKE_BASE], $args));
    expect($code)->toBe($exit);

    return Artisan::output();
}

function requestCookie(Request $request): string
{
    $cookie = '';
    foreach ($request->headers() as $name => $values) {
        if (strcasecmp((string) $name, 'Cookie') !== 0) {
            continue;
        }
        $cookie = implode('; ', array_map(strval(...), $values));
    }

    return $cookie;
}

beforeEach(function () {
    config(['olym.guest_login' => false]);
});

it('passes every check and names each one', function () {
    config(['olym.guest_login' => true]);
    $question = smokePdf();
    fakePublicSite();

    $output = runSmoke(0);

    expect($output)
        ->toContain('home ok')
        ->toContain('login ok')
        ->toContain('guest ok')
        ->toContain('pdf ok')
        ->toContain('pdfs/questions/question_'.$question->id.'.pdf')
        ->toContain('up skipped');
});

it('fails when the home page is not 200', function () {
    smokePdf();
    fakePublicSite(['home' => ['status' => 500, 'body' => smokeHome()]]);

    expect(runSmoke(1))->toContain('home FAIL: status 500');
});

it('fails when the home page has no login link', function () {
    smokePdf();
    fakePublicSite(['home' => ['body' => '<html>welcome</html>']]);

    expect(runSmoke(1))->toContain('home FAIL: login link missing');
});

it('accepts a login link on this host', function () {
    smokePdf();
    fakePublicSite(['home' => ['body' => smokeHome('https://smoke.test/login')]]);

    expect(runSmoke(0))->toContain('home ok');
});

it('rejects a login link to another host', function () {
    smokePdf();
    fakePublicSite(['home' => ['body' => smokeHome('https://app.example/login')]]);

    expect(runSmoke(1))->toContain('home FAIL: login link missing');
});

it('fails when login is not 200', function () {
    smokePdf();
    fakePublicSite(['login' => ['status' => 404]]);

    expect(runSmoke(1))->toContain('login FAIL: status 404');
});

it('skips guest login when it is off and still exits 0', function () {
    smokePdf();
    fakePublicSite();

    $output = runSmoke(0);

    expect($output)->toContain('guest skipped: guest login is off')->and(Question::count())->toBe(1);
    Http::assertNotSent(fn (Request $request) => strtoupper($request->method()) === 'POST');
});

it('posts the guest form with the csrf token and the session cookie', function () {
    config(['olym.guest_login' => true]);
    smokePdf();
    fakePublicSite();

    expect(runSmoke(0))->toContain('guest ok');

    Http::assertSent(function (Request $request) {
        if (strtoupper($request->method()) !== 'POST' || ! str_ends_with($request->url(), '/guest')) {
            return false;
        }

        expect($request->data()['_token'] ?? null)->toBe('csrf-token-value')
            ->and(requestCookie($request))->toContain('laravel_session=sess-abc')
            ->and(parse_url($request->url(), PHP_URL_HOST))->toBe('smoke.test');

        return true;
    });

    Http::assertSent(function (Request $request) {
        if (! str_ends_with($request->url(), '/showcase')) {
            return false;
        }

        expect(requestCookie($request))->toContain('laravel_session=after-login')
            ->and(parse_url($request->url(), PHP_URL_HOST))->toBe('smoke.test');

        return true;
    });
});

it('follows a root-relative showcase redirect on the same host', function () {
    config(['olym.guest_login' => true]);
    smokePdf();
    fakePublicSite(['guest' => ['headers' => ['Location' => '/showcase']]]);

    expect(runSmoke(0))->toContain('guest ok');
});

it('fails when guest login redirects somewhere other than showcase', function () {
    config(['olym.guest_login' => true]);
    smokePdf();
    fakePublicSite(['guest' => ['headers' => ['Location' => 'https://smoke.test/dashboard']]]);

    expect(runSmoke(1))->toContain('guest FAIL: redirect was not /showcase');
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/dashboard'));
});

it('fails when the showcase page has no category heading', function () {
    config(['olym.guest_login' => true]);
    smokePdf();
    fakePublicSite(['showcase' => ['body' => '<h1>Showcase</h1>']]);

    expect(runSmoke(1))->toContain('guest FAIL: category heading missing');
});

it('fails when the showcase shows only locked cards', function () {
    config(['olym.guest_login' => true]);
    smokePdf();
    $locked = '<section data-showcase-locked><h2 class="mb-4 text-base font-semibold text-gray-900 dark:text-gray-100">Not available</h2><ul data-category="voting"></ul></section>';
    fakePublicSite(['showcase' => ['body' => $locked]]);

    expect(runSmoke(1))->toContain('guest FAIL: category heading missing');
});

it('follows the dashboard when that is the landing page', function () {
    config(['olym.guest_login' => true, 'olym.landing' => 'dashboard']);
    smokePdf();
    fakePublicSite(['guest' => ['headers' => [
        'Location' => 'https://smoke.test/dashboard',
        'Set-Cookie' => 'laravel_session=after-login; Path=/; HttpOnly',
    ]]]);

    expect(runSmoke(0))->toContain('guest ok: /dashboard');
});

it('fails when the showcase page is not 200', function () {
    config(['olym.guest_login' => true]);
    smokePdf();
    fakePublicSite(['showcase' => ['status' => 500, 'body' => SMOKE_HEADING]]);

    expect(runSmoke(1))->toContain('guest FAIL: status 500');
});

it('fails when a master pdf is served to a guest', function () {
    smokePdf();
    fakePublicSite(['pdf' => ['status' => 200, 'body' => "%PDF-1.4\n", 'headers' => ['Content-Type' => 'application/pdf']]]);

    expect(runSmoke(1))->toContain('pdf FAIL: served to a guest');
});

it('fails when a guest pdf request is redirected anywhere but the login page', function (string $location) {
    smokePdf();
    fakePublicSite(['pdf' => ['status' => 302, 'body' => '', 'headers' => ['Location' => $location]]]);

    expect(runSmoke(1))->toContain('pdf FAIL: guest not sent to login');
})->with([
    'other page' => 'https://smoke.test/dashboard',
    'other host' => 'https://evil.test/login',
]);

it('fails when the database has no public master pdf', function () {
    fakePublicSite();

    expect(runSmoke(1))->toContain('pdf FAIL: no master PDF in the database');
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/pdfs/'));
});

it('does not fetch a private translation path', function () {
    smokePdf('pdfs/questions_translated/translation_1.pdf');
    fakePublicSite();

    expect(runSmoke(1))->toContain('pdf FAIL: no master PDF in the database');
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'questions_translated'));
});

it('skips /up when the route is not registered', function () {
    smokePdf();
    fakePublicSite();

    expect(runSmoke(0))->toContain('up skipped: no /up route');
    Http::assertNotSent(fn (Request $request) => str_ends_with($request->url(), '/up'));
});

it('fails when /up is registered and returns 500', function () {
    smokePdf();
    Route::get('/up', fn () => response('down', 500));
    fakePublicSite(['up' => ['status' => 500, 'body' => 'down']]);

    expect(runSmoke(1))->toContain('up FAIL: status 500');
});

it('reports a connection failure without a stack trace', function () {
    config(['olym.guest_login' => true]);
    smokePdf();
    fakePublicSite([], true);

    $output = runSmoke(1);

    expect($output)
        ->toContain('home FAIL: connection failed')
        ->toContain('login FAIL: connection failed')
        ->toContain('guest FAIL: connection failed')
        ->toContain('pdf FAIL: connection failed')
        ->not->toContain('Stack trace')
        ->not->toContain('#0')
        ->not->toContain('ConnectionException');
});

it('prints json for the same checks and keeps the exit code', function () {
    config(['olym.guest_login' => true]);
    smokePdf();
    fakePublicSite();

    $output = runSmoke(0, ['--json' => true]);
    $payload = json_decode($output, true);

    expect($payload['checks'])->toHaveCount(5)
        ->and(array_column($payload['checks'], 'name'))->toBe(['home', 'login', 'guest', 'pdf', 'up'])
        ->and(collect($payload['checks'])->every(fn ($check) => array_key_exists('ok', $check) && array_key_exists('skipped', $check) && array_key_exists('detail', $check)))->toBeTrue()
        ->and(collect($payload['checks'])->firstWhere('name', 'up')['skipped'])->toBeTrue()
        ->and(collect($payload['checks'])->firstWhere('name', 'guest')['ok'])->toBeTrue();
});

it('returns a failing exit code from json output too', function () {
    smokePdf();
    fakePublicSite(['login' => ['status' => 503]]);

    $output = runSmoke(1, ['--json' => true]);
    $login = collect(json_decode($output, true)['checks'])->firstWhere('name', 'login');

    expect($login['ok'])->toBeFalse()->and($login['detail'])->toBe('status 503');
});

it('fails a redirect to another host and does not follow it', function () {
    smokePdf();
    fakePublicSite(['home' => ['status' => 302, 'headers' => ['Location' => 'https://evil.example/']]]);

    expect(runSmoke(1))->toContain('home FAIL: redirect to another host');
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'evil.example'));
});

it('fails a guest redirect to another host and does not follow it', function () {
    config(['olym.guest_login' => true]);
    smokePdf();
    fakePublicSite(['guest' => ['headers' => ['Location' => 'https://evil.example/showcase']]]);

    expect(runSmoke(1))->toContain('guest FAIL: redirect to another host');
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'evil.example'));
});

it('rejects an empty host and a base url that includes a path', function (string $base, string $line) {
    Http::preventStrayRequests();
    Http::fake();

    test()->artisan('olym:smoke', ['base_url' => $base])->assertExitCode(1)->expectsOutputToContain($line);
    Http::assertNothingSent();
})->with([
    'empty host' => ['https://', 'empty host'],
    'path' => ['https://smoke.test/extra', 'base url must not include a path'],
    'user info' => ['https://user:secret@smoke.test', 'unusable base url'],
    'query' => ['https://smoke.test/?x=1', 'base url must not include a path'],
    'fragment' => ['https://smoke.test/#top', 'base url must not include a path'],
]);

it('does not fetch a master path that climbs out of the questions directory', function (string $path) {
    smokePdf($path);
    fakePublicSite();

    expect(runSmoke(1))->toContain('pdf FAIL: no master PDF in the database');
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/pdfs/'));
})->with([
    'dot segments' => 'pdfs/questions/../../.env',
    'backslash then dot segments' => 'pdfs\\questions\\..\\secret.pdf',
]);

it('fails when the guest form, token or session cookie is missing', function (string $detail, array $home) {
    config(['olym.guest_login' => true]);
    smokePdf();
    fakePublicSite(['home' => $home]);

    expect(runSmoke(1))->toContain('guest FAIL: '.$detail);
})->with([
    'form' => ['guest form not found', ['body' => smokeHome('/login', '/not-guest')]],
    'token' => ['CSRF token missing', ['body' => '<a href="/login">Log in</a><form method="POST" action="/guest"></form>']],
    'cookie' => ['session cookie missing', ['headers' => []]],
]);

it('fails a guest pdf request that errors', function () {
    smokePdf();
    fakePublicSite(['pdf' => ['status' => 500, 'body' => '', 'headers' => []]]);

    expect(runSmoke(1))->toContain('pdf FAIL: status 500');
});
