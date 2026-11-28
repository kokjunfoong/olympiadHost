<?php

namespace App\Support\Simulation;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\User;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Testing\Concerns\MakesHttpRequests;
use Illuminate\Testing\TestResponse;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/**
 * Sends requests through the real HTTP kernel (routes, middleware, gates)
 * as a given user, the way the framework's own feature tests do, but without
 * needing PHPUnit, so the same scenario runs from a test and from artisan.
 * Every call is logged as a step and any 5xx aborts the run.
 */
final class SimClient
{
    use MakesHttpRequests;

    /** @var list<array{n:int,step:string,actor:string,route:string,status:int,ms:float}> */
    public array $steps = [];

    public function __construct(public $app)
    {
        $this->serverVariables = [];
    }

    public static function make(Application $app): self
    {
        return new self($app);
    }

    /**
     * A client for an artisan run (olym:simulate, olym:demo): the run writes hundreds of
     * requests worth of PDFs and fake sessions, so sessions stay in memory and CSRF is off.
     */
    public static function forConsole(Application $app): self
    {
        ini_set('memory_limit', '1G');
        config(['session.driver' => 'array']);
        $app->instance(VerifyCsrfToken::class, new class($app, $app['encrypter']) extends VerifyCsrfToken
        {
            public function handle($request, \Closure $next)
            {
                return $next($request);
            }
        });

        return self::make($app);
    }

    public function as(User $user): void
    {
        $fresh = User::findOrFail($user->id);
        $auth = $this->app['auth'];
        $auth->forgetGuards();
        $auth->guard('web')->setUser($fresh);
        $auth->shouldUse('web');
    }

    public function logout(): void
    {
        $this->app['auth']->forgetGuards();
    }

    /** @param int|list<int> $expect */
    public function send(string $step, ?User $actor, string $method, string $uri, array $data = [], array $files = [], int|array $expect = [200, 302], bool $allowErrors = false): TestResponse
    {
        $actor ? $this->as($actor) : $this->logout();
        $started = microtime(true);
        $response = $this->call($method, $uri, $data, [], $files);
        $this->record($step, $actor, "$method $uri", $response->getStatusCode(), $started, $expect, substr(strip_tags($response->getContent() ?: ''), 0, 300));

        $errors = $response->isRedirection() ? session('errors') : null;
        if (! $allowErrors && $errors && $errors->any()) {
            throw new SimulationFailure("Step '$step' was redirected back with validation errors: ".implode('; ', $errors->all()));
        }

        return $response;
    }

    /** @param int|list<int> $expect */
    public function livewire(string $step, User $actor, string $component, array $params, callable $act, int|array $expect = 200): Testable
    {
        $this->as($actor);
        $started = microtime(true);
        $redirector = $this->app->make('redirect');
        try {
            $testable = Livewire::test($component, $params);
            $act($testable);
        } finally {
            // Livewire swaps the redirector while a component runs and may not put it back after an aborted call.
            $this->app->instance('redirect', $redirector);
        }
        $state = (new \ReflectionProperty($testable, 'lastState'))->getValue($testable);
        $status = $state->getResponse()?->getStatusCode() ?? 200;
        $this->record($step, $actor, 'livewire '.class_basename($component), $status, $started, $expect, '');

        return $testable;
    }

    private function record(string $step, ?User $actor, string $route, int $status, float $started, int|array $expect, string $body): void
    {
        $this->steps[] = [
            'n' => count($this->steps) + 1,
            'step' => $step,
            'actor' => $actor?->name ?? 'guest',
            'route' => $route,
            'status' => $status,
            'ms' => round((microtime(true) - $started) * 1000, 1),
        ];

        $expect = (array) $expect;
        if ($status >= 500 || ! in_array($status, $expect, true)) {
            throw new SimulationFailure("Step '$step' as ".($actor?->name ?? 'guest')." [$route] returned $status, expected ".implode('/', $expect).". $body");
        }
    }
}
