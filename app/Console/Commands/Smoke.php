<?php

namespace App\Console\Commands;

use App\Models\Question;
use App\Providers\RouteServiceProvider;
use GuzzleHttp\Exception\TransferException;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Throwable;

class Smoke extends Command
{
    protected $signature = 'olym:smoke {base_url} {--json : print one JSON object}';

    protected $description = 'Check the public site: home, login, guest entry, one master PDF, and /up';

    // A usable category section. The locked "not available" block uses the same h2 class, so the heading text is not enough.
    private const SHOWCASE_CATEGORY = '<section class="mb-6" data-category="';

    public function handle(): int
    {
        [$base, $problem] = $this->parseBase((string) $this->argument('base_url'));
        if ($base === null) {
            return $this->finish([$this->failed('base', $problem ?? 'unusable base url')]);
        }

        $checks = [
            $this->checkHome($base),
            $this->checkLogin($base),
            $this->checkGuest($base),
            $this->checkPdf($base),
            $this->checkUp($base),
        ];

        return $this->finish($checks);
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    private function parseBase(string $raw): array
    {
        $raw = trim($raw);
        if ($raw === '' || preg_match('/[[:cntrl:][:space:]\\\\]/', $raw) === 1) {
            return [null, 'unusable base url'];
        }

        $parts = parse_url($raw);
        if (! is_array($parts)) {
            if (preg_match('#^https?://#i', $raw) === 1) {
                return [null, 'empty host'];
            }

            return [null, 'unusable base url'];
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if (! in_array($scheme, ['http', 'https'], true)) {
            return [null, 'unusable base url'];
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            return [null, 'unusable base url'];
        }

        $host = strtolower((string) ($parts['host'] ?? ''));
        if ($host === '') {
            return [null, 'empty host'];
        }

        $path = (string) ($parts['path'] ?? '');
        if (($path !== '' && $path !== '/') || array_key_exists('query', $parts) || array_key_exists('fragment', $parts)) {
            return [null, 'base url must not include a path'];
        }

        $port = isset($parts['port']) ? ':'.(int) $parts['port'] : '';
        $hostOut = str_contains($host, ':') && ! str_starts_with($host, '[') ? '['.$host.']' : $host;

        return [$scheme.'://'.$hostOut.$port, null];
    }

    /**
     * @return array{name: string, ok: bool, skipped: bool, detail: string}
     */
    private function checkHome(string $base): array
    {
        $response = $this->send(fn () => $this->http()->get($base.'/'));
        if (is_string($response)) {
            return $this->failed('home', $response);
        }

        $problem = $this->statusProblem($base, $response);
        if ($problem !== null) {
            return $this->failed('home', $problem);
        }

        if (! $this->hasLoginLink($base, $response->body())) {
            return $this->failed('home', 'login link missing');
        }

        return $this->pass('home', '200');
    }

    /**
     * @return array{name: string, ok: bool, skipped: bool, detail: string}
     */
    private function checkLogin(string $base): array
    {
        $response = $this->send(fn () => $this->http()->get($base.$this->loginPath()));
        if (is_string($response)) {
            return $this->failed('login', $response);
        }

        $problem = $this->statusProblem($base, $response);
        if ($problem !== null) {
            return $this->failed('login', $problem);
        }

        return $this->pass('login', '200');
    }

    /**
     * @return array{name: string, ok: bool, skipped: bool, detail: string}
     */
    private function checkGuest(string $base): array
    {
        if (! config('olym.guest_login')) {
            return $this->skip('guest', 'guest login is off');
        }

        $page = $this->send(fn () => $this->http()->get($base.'/'));
        if (is_string($page)) {
            return $this->failed('guest', $page);
        }

        $problem = $this->statusProblem($base, $page);
        if ($problem !== null) {
            return $this->failed('guest', $problem);
        }

        if ($this->guestActionPath($page->body()) === null) {
            return $this->failed('guest', 'guest form not found');
        }

        $token = $this->csrfToken($page->body());
        if ($token === null) {
            return $this->failed('guest', 'CSRF token missing');
        }

        // The HTTP client drops cookies between calls, so the session cookie is copied onto the POST.
        $cookies = $this->cookiesFrom($page);
        if ($cookies === []) {
            return $this->failed('guest', 'session cookie missing');
        }

        $post = $this->send(fn () => $this->httpWithCookies($cookies, $base)->asForm()->post($base.$this->guestPath(), [
            '_token' => $token,
        ]));
        if (is_string($post)) {
            return $this->failed('guest', $post);
        }

        $home = RouteServiceProvider::home();
        $redirect = $this->classifyRedirect($base, $post, $home);
        if ($redirect === 'other-host') {
            return $this->failed('guest', 'redirect to another host');
        }
        if ($redirect !== 'ok') {
            return $this->failed('guest', $post->redirect() ? 'redirect was not '.$home : 'status '.$post->status());
        }

        $cookies = array_merge($cookies, $this->cookiesFrom($post));
        $landed = $this->send(fn () => $this->httpWithCookies($cookies, $base)->get($base.$home));
        if (is_string($landed)) {
            return $this->failed('guest', $landed);
        }

        $problem = $this->statusProblem($base, $landed);
        if ($problem !== null) {
            return $this->failed('guest', $problem);
        }

        if ($home === '/showcase' && ! str_contains($landed->body(), self::SHOWCASE_CATEGORY)) {
            return $this->failed('guest', 'category heading missing');
        }

        return $this->pass('guest', $home === '/showcase' ? 'showcase' : $home);
    }

    /**
     * @return array{name: string, ok: bool, skipped: bool, detail: string}
     */
    private function checkPdf(string $base): array
    {
        // Master question PDFs are stored under public/pdfs/questions but are for logged-in users only:
        // a guest request must be sent to the login page, never served the file.
        $path = $this->publicMasterPath();
        if ($path === null) {
            return $this->failed('pdf', 'no master PDF in the database');
        }

        $response = $this->send(fn () => $this->http()->get($base.'/'.$path));
        if (is_string($response)) {
            return $this->failed('pdf', $response);
        }

        if (! $response->redirect()) {
            return $this->failed('pdf', $response->status() === 200 ? 'served to a guest' : 'status '.$response->status());
        }
        $target = $this->redirectTarget($base, trim($response->header('Location')));
        if ($target === null || ! $target['same_host'] || ! str_ends_with((string) parse_url(trim($response->header('Location')), PHP_URL_PATH), '/login')) {
            return $this->failed('pdf', 'guest not sent to login');
        }

        return $this->pass('pdf', $path);
    }

    /**
     * @return array{name: string, ok: bool, skipped: bool, detail: string}
     */
    private function checkUp(string $base): array
    {
        if (! $this->hasUpRoute()) {
            return $this->skip('up', 'no /up route');
        }

        $response = $this->send(fn () => $this->http()->get($base.'/up'));
        if (is_string($response)) {
            return $this->failed('up', $response);
        }

        $problem = $this->statusProblem($base, $response);
        if ($problem !== null) {
            return $this->failed('up', $problem);
        }

        return $this->pass('up', '200');
    }

    private function publicMasterPath(): ?string
    {
        $paths = Question::query()
            ->where('file_path', 'like', 'pdfs/questions/%')
            ->orderBy('id')
            ->pluck('file_path');

        foreach ($paths as $path) {
            if (! is_string($path)) {
                continue;
            }
            $normalized = $this->normalizedMasterPath($path);
            if ($normalized !== null) {
                return $normalized;
            }
        }

        return null;
    }

    private function normalizedMasterPath(string $path): ?string
    {
        $path = str_replace('\\', '/', trim($path));
        $path = ltrim($path, '/');
        if (str_contains($path, '..') || str_contains($path, "\0")) {
            return null;
        }
        if (preg_match('#^pdfs/questions/[^/]+\.pdf$#', $path) !== 1) {
            return null;
        }

        return $path;
    }

    private function hasUpRoute(): bool
    {
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if ($route->uri() === 'up' && in_array('GET', $route->methods(), true)) {
                return true;
            }
        }

        return false;
    }

    private function hasLoginLink(string $base, string $body): bool
    {
        $expected = $this->loginPath();
        if (preg_match_all('/\bhref\s*=\s*(["\'])([^"\']+)\1/i', $body, $matches) < 1) {
            return false;
        }

        foreach ($matches[2] as $href) {
            if (! is_string($href)) {
                continue;
            }
            $href = html_entity_decode($href, ENT_QUOTES);
            if (str_starts_with($href, '/') && ! str_starts_with($href, '//')) {
                if ($this->pathOf($href) === $expected) {
                    return true;
                }

                continue;
            }
            $target = $this->redirectTarget($base, $href);
            if ($target !== null && $target['same_host'] && $target['path'] === $expected) {
                return true;
            }
        }

        return false;
    }

    private function guestActionPath(string $body): ?string
    {
        if (preg_match_all('/<form\b[^>]*>/i', $body, $forms) < 1) {
            return null;
        }

        $expected = $this->guestPath();
        foreach ($forms[0] as $tag) {
            if (! is_string($tag) || preg_match('/\baction\s*=\s*(["\'])([^"\']+)\1/i', $tag, $action) !== 1) {
                continue;
            }
            $path = $this->pathOf(html_entity_decode($action[2], ENT_QUOTES));
            if ($path === $expected) {
                return $path;
            }
        }

        return null;
    }

    private function csrfToken(string $body): ?string
    {
        if (preg_match_all('/<input\b[^>]*>/i', $body, $tags) < 1) {
            return null;
        }

        foreach ($tags[0] as $tag) {
            if (! is_string($tag) || preg_match('/\bname\s*=\s*(["\'])_token\1/i', $tag) !== 1) {
                continue;
            }
            if (preg_match('/\bvalue\s*=\s*(["\'])([^"\']*)\1/i', $tag, $value) !== 1) {
                continue;
            }
            $token = html_entity_decode($value[2], ENT_QUOTES);
            if ($token !== '') {
                return $token;
            }
        }

        return null;
    }

    /**
     * @return array<string, string>
     */
    private function cookiesFrom(Response $response): array
    {
        $cookies = [];
        foreach ($response->headers() as $name => $values) {
            if (strcasecmp((string) $name, 'Set-Cookie') !== 0) {
                continue;
            }
            foreach ($values as $line) {
                $pair = trim(explode(';', (string) $line, 2)[0]);
                $eq = strpos($pair, '=');
                if ($eq === false || $eq === 0) {
                    continue;
                }
                $cookieName = substr($pair, 0, $eq);
                if ($cookieName === '' || str_contains($cookieName, ' ')) {
                    continue;
                }
                $cookies[$cookieName] = substr($pair, $eq + 1);
            }
        }

        return $cookies;
    }

    /**
     * @param  array<string, string>  $cookies
     */
    private function httpWithCookies(array $cookies, string $base): PendingRequest
    {
        $request = $this->http();
        if ($cookies === []) {
            return $request;
        }

        $host = (string) parse_url($base, PHP_URL_HOST);
        $header = [];
        foreach ($cookies as $name => $value) {
            $header[] = $name.'='.$value;
        }

        return $request->withHeaders(['Cookie' => implode('; ', $header)])->withCookies($cookies, $host);
    }

    private function http(): PendingRequest
    {
        return Http::connectTimeout(3)->timeout(5)->withoutRedirecting();
    }

    /**
     * @param  callable(): Response  $request
     */
    private function send(callable $request): Response|string
    {
        try {
            return $request();
        } catch (ConnectionException|TransferException $e) {
            return $this->connectionDetail($e);
        }
    }

    private function connectionDetail(Throwable $e): string
    {
        $message = trim(strtok($e->getMessage(), "\r\n") ?: '');
        if ($message === '' || str_contains($message, 'Stack trace')) {
            return 'connection failed';
        }
        if (strlen($message) > 180) {
            $message = substr($message, 0, 180);
        }

        return 'connection failed: '.$message;
    }

    private function statusProblem(string $base, Response $response): ?string
    {
        if ($response->redirect()) {
            $location = trim($response->header('Location'));
            $target = $location === '' ? null : $this->redirectTarget($base, $location);
            if ($target !== null && ! $target['same_host']) {
                return 'redirect to another host';
            }
        }

        if ($response->status() !== 200) {
            return 'status '.$response->status();
        }

        return null;
    }

    private function classifyRedirect(string $base, Response $response, string $expectedPath): string
    {
        if (! $response->redirect()) {
            return 'not-redirect';
        }

        $location = trim($response->header('Location'));
        $target = $location === '' ? null : $this->redirectTarget($base, $location);
        if ($target === null || ! $target['same_host']) {
            return 'other-host';
        }
        if ($target['path'] !== $expectedPath) {
            return 'wrong-path';
        }

        return 'ok';
    }

    /**
     * @return array{same_host: bool, path: string}|null
     */
    private function redirectTarget(string $base, string $location): ?array
    {
        if ($location === '' || str_starts_with($location, '\\')) {
            return null;
        }

        $baseParts = parse_url($base);
        if (! is_array($baseParts) || ! isset($baseParts['host'])) {
            return null;
        }

        $baseHost = strtolower((string) $baseParts['host']);
        $baseScheme = strtolower((string) ($baseParts['scheme'] ?? 'https'));
        $basePort = (int) ($baseParts['port'] ?? ($baseScheme === 'https' ? 443 : 80));

        if (str_starts_with($location, '/') && ! str_starts_with($location, '//')) {
            $path = parse_url($location, PHP_URL_PATH);

            return is_string($path) && $path !== ''
                ? ['same_host' => true, 'path' => $this->trimSlash($path)]
                : null;
        }

        $absolute = str_starts_with($location, '//') ? $baseScheme.':'.$location : $location;
        $parts = parse_url($absolute);
        if (! is_array($parts) || ! isset($parts['host']) || (string) $parts['host'] === '') {
            return null;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? $baseScheme));
        $port = (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80));
        $path = $this->trimSlash((string) ($parts['path'] ?? '/'));

        return [
            'same_host' => strtolower((string) $parts['host']) === $baseHost && $port === $basePort,
            'path' => $path,
        ];
    }

    private function pathOf(string $url): ?string
    {
        if (str_starts_with($url, '//')) {
            $url = 'https:'.$url;
        }
        $path = parse_url($url, PHP_URL_PATH);
        if (! is_string($path) || $path === '') {
            return null;
        }

        return $this->trimSlash($path);
    }

    private function loginPath(): string
    {
        return $this->routePath('login');
    }

    private function guestPath(): string
    {
        return $this->routePath('guest.login');
    }

    private function routePath(string $name): string
    {
        $url = route($name, absolute: false);
        if (str_contains($url, '://') || str_starts_with($url, '//')) {
            return $this->trimSlash($this->pathOf($url) ?? '/');
        }

        return $this->trimSlash(str_starts_with($url, '/') ? $url : '/'.$url);
    }

    private function trimSlash(string $path): string
    {
        if ($path !== '/' && str_ends_with($path, '/')) {
            return rtrim($path, '/');
        }

        return $path === '' ? '/' : $path;
    }

    /**
     * @param  list<array{name: string, ok: bool, skipped: bool, detail: string}>  $checks
     */
    private function finish(array $checks): int
    {
        $failed = false;
        foreach ($checks as $check) {
            if (! $check['ok']) {
                $failed = true;
            }
        }

        if ($this->option('json')) {
            $encoded = json_encode(['checks' => $checks], JSON_UNESCAPED_SLASHES);
            if (! is_string($encoded)) {
                $this->error('Could not encode the smoke result.');

                return self::FAILURE;
            }
            $this->line($encoded);

            return $failed ? self::FAILURE : self::SUCCESS;
        }

        foreach ($checks as $check) {
            if ($check['skipped']) {
                $this->line($check['name'].' skipped: '.$check['detail']);
            } elseif ($check['ok']) {
                $this->line($check['name'].' ok: '.$check['detail']);
            } else {
                $this->line($check['name'].' FAIL: '.$check['detail']);
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @return array{name: string, ok: bool, skipped: bool, detail: string}
     */
    private function pass(string $name, string $detail): array
    {
        return $this->result($name, true, false, $detail);
    }

    /**
     * @return array{name: string, ok: bool, skipped: bool, detail: string}
     */
    private function failed(string $name, string $detail): array
    {
        return $this->result($name, false, false, $detail);
    }

    /**
     * @return array{name: string, ok: bool, skipped: bool, detail: string}
     */
    private function skip(string $name, string $detail): array
    {
        return $this->result($name, true, true, $detail);
    }

    /**
     * @return array{name: string, ok: bool, skipped: bool, detail: string}
     */
    private function result(string $name, bool $ok, bool $skipped, string $detail): array
    {
        return [
            'name' => $name,
            'ok' => $ok,
            'skipped' => $skipped,
            'detail' => $detail,
        ];
    }
}
