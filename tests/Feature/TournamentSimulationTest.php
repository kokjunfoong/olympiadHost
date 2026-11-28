<?php

use App\Events\PollStateChanged;
use App\Events\VoteChanged;
use App\Models\Poll;
use App\Models\User;
use App\Support\Simulation\SimClient;
use App\Support\Simulation\TournamentScenario;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

const SIM_STUDENTS = 5;

afterEach(function () {
    foreach (File::directories(public_path('pdfs')) as $dir) {
        File::deleteDirectory($dir);
    }
});

ini_set('memory_limit', '1G');

it('runs a whole tournament through the real routes', function () {
    Storage::fake('public');
    $client = SimClient::make($this->app);
    $scenario = new TournamentScenario($client, countries: 4, studentsPer: SIM_STUDENTS, ocr: true);

    $started = microtime(true);
    $scenario->run();
    $rows = $scenario->results();

    $statuses = array_column($client->steps, 'status');
    expect(max($statuses))->toBeLessThan(500)
        ->and(count($client->steps))->toBeGreaterThan(400)
        ->and($rows)->toHaveCount(4)
        ->and(array_sum(array_column($rows, 'students')))->toBe(4 * SIM_STUDENTS);

    fwrite(STDERR, sprintf("\nsimulation: %d steps in %.1fs\n", count($client->steps), microtime(true) - $started));
})->group('simulation');

it('refuses to simulate in production without --force', function () {
    $this->app['env'] = 'production';

    $this->artisan('olym:simulate')->expectsOutputToContain('Refusing to run in production')->assertFailed();

    expect(User::count())->toBe(0);
})->group('simulation');

it('logs every step and the refusals', function () {
    Storage::fake('public');
    $client = SimClient::make($this->app);
    (new TournamentScenario($client, countries: 2, studentsPer: 2, sectionCount: 2, questionsPer: 2))->run();

    $refused = array_filter($client->steps, fn ($s) => $s['status'] === 403);
    expect($refused)->not->toBeEmpty()
        ->and($client->steps[0])->toHaveKeys(['n', 'step', 'actor', 'route', 'status', 'ms']);
})->group('simulation');

it('broadcasts the tallies during the voting phase and nothing about who voted', function () {
    Storage::fake('public');
    Event::fake([VoteChanged::class, PollStateChanged::class]);
    $client = SimClient::make($this->app);
    (new TournamentScenario($client, countries: 3, studentsPer: 2, sectionCount: 2, questionsPer: 2))->run();

    Event::assertDispatched(PollStateChanged::class, fn ($e) => $e->state === 'live' && $e->open);
    Event::assertDispatched(PollStateChanged::class, fn ($e) => $e->state === 'closed');
    Event::assertDispatched(VoteChanged::class);

    $events = Event::dispatched(VoteChanged::class)->map(fn ($args) => $args[0]);
    $final = Poll::where('title', 'Exam venue')->first();
    $last = $events->last(fn (VoteChanged $e) => $e->pollId === $final->id);
    expect($events->count())->toBeGreaterThan(0)->and($last)->not->toBeNull();
    foreach ($events as $e) {
        expect(array_keys($e->broadcastWith()))->toBe(['poll_id', 'tallies']);
        expect(collect($e->tallies)->sum('votes'))->toBeLessThanOrEqual(3);
        expect(collect($e->tallies)->every(fn ($t) => array_keys($t) === ['option_id', 'votes']))->toBeTrue();
    }
    $latestVenue = $final->options()->orderBy('id')->get()->map(fn ($o) => ['option_id' => $o->id, 'votes' => $o->votes])->all();
    expect($last->tallies)->toBe($latestVenue);
})->group('simulation');

it('runs the tournament with every demo switch on, as olym:demo does on a showcase server', function () {
    Storage::fake('public');
    config([
        'olym.demo.leader_authoring' => true,
        'olym.team_generator.enabled' => true,
        'olym.registration_open' => true,
        'olym.landing' => 'dashboard',
    ]);
    $client = SimClient::make($this->app);
    (new TournamentScenario($client, countries: 2, studentsPer: 2, ocr: false))->run();

    expect(max(array_column($client->steps, 'status')))->toBeLessThan(500)
        ->and(config('olym.demo.leader_authoring'))->toBeTrue();
})->group('simulation');
