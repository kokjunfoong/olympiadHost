<?php

use App\Events\PollStateChanged;
use App\Events\VoteChanged;
use App\Livewire\PollForm;
use App\Livewire\UpdatePoll;
use App\Livewire\VotePoll;
use App\Models\AuditEvent;
use App\Models\Delegation;
use App\Models\Option;
use App\Models\Poll;
use App\Models\User;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;

beforeEach(function () {
    $this->withoutMiddleware(VerifyCsrfToken::class);
    $this->gaul = Delegation::factory()->create(['name' => 'Gaul']);
    $this->rome = Delegation::factory()->create(['name' => 'Rome']);
    $this->leader = User::factory()->withoutRole()->create(['name' => 'Asterix Leader']);
    $this->leader->grantRole('leader', $this->gaul);
    $this->rival = User::factory()->withoutRole()->create();
    $this->rival->grantRole('leader', $this->rome);
    $this->host = User::factory()->create(['role_id' => 1]);
    $this->poll = Poll::factory()->create();
    $this->opts = Option::factory()->count(2)->create(['poll_id' => $this->poll->id]);
});

function useReverb(string $host = '127.0.0.1', int $port = 1): void
{
    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.key' => 'k', 'broadcasting.connections.reverb.secret' => 's', 'broadcasting.connections.reverb.app_id' => '1',
        'broadcasting.connections.reverb.options' => ['host' => $host, 'port' => $port, 'scheme' => 'http', 'useTLS' => false],
        'olym.live.enabled' => true, 'olym.live.key' => 'k',
    ]);
    app(BroadcastManager::class)->forgetDrivers();
    require base_path('routes/channels.php');
}

test('casting, moving and withdrawing a vote broadcast only the aggregate tallies', function () {
    Event::fake([VoteChanged::class, PollStateChanged::class]);

    $this->actingAs($this->leader)->post(route('vote', $this->opts[0]->id));
    $this->actingAs($this->rival)->post(route('vote', $this->opts[0]->id));
    $this->actingAs($this->rival)->post(route('vote', $this->opts[1]->id));
    $this->actingAs($this->leader)->post(route('unvote', $this->opts[0]->id));

    Event::assertDispatchedTimes(VoteChanged::class, 4);
    Event::assertDispatched(VoteChanged::class, function (VoteChanged $e) {
        return $e->pollId === $this->poll->id
            && $e->broadcastWith() === ['poll_id' => $this->poll->id, 'tallies' => [['option_id' => $this->opts[0]->id, 'votes' => 2], ['option_id' => $this->opts[1]->id, 'votes' => 0]]];
    });
    Event::assertDispatched(VoteChanged::class, fn (VoteChanged $e) => $e->broadcastWith()['tallies'] === [['option_id' => $this->opts[0]->id, 'votes' => 0], ['option_id' => $this->opts[1]->id, 'votes' => 1]]);
});

test('a refused vote broadcasts nothing', function () {
    Event::fake([VoteChanged::class]);

    $this->actingAs($this->leader)->post(route('vote', $this->opts[0]->id));
    $this->actingAs($this->leader)->post(route('vote', $this->opts[0]->id))->assertSessionHas('error');
    $this->actingAs($this->host)->post(route('vote', $this->opts[0]->id))->assertForbidden();

    Event::assertDispatchedTimes(VoteChanged::class, 1);
});

test('broadcast payloads carry no voter, delegation or user data', function () {
    $this->actingAs($this->leader)->post(route('vote', $this->opts[0]->id));

    foreach ([VoteChanged::for($this->poll), PollStateChanged::for($this->poll)] as $event) {
        $json = json_encode($event->broadcastWith());
        expect($json)->not->toContain('Gaul')->not->toContain('Asterix')->not->toContain('delegation')->not->toContain('user')
            ->and($event->broadcastOn()->name)->toBe('private-polls')
            ->and($event)->toBeInstanceOf(ShouldBroadcast::class);
    }
    expect(array_keys(PollStateChanged::for($this->poll)->broadcastWith()))->toBe(['poll_id', 'state', 'open', 'end_time', 'deleted']);
});

test('poll create, edit, open, close and delete broadcast the poll state', function () {
    Event::fake([PollStateChanged::class]);

    Livewire::actingAs($this->host)->test(PollForm::class)
        ->set('title', 'Venue')->set('description', 'Where')->set('end_time', 30)->set('state', 'draft')->set('options', ['A', 'B'])->call('submitForm');
    $new = Poll::where('title', 'Venue')->first();
    Event::assertDispatched(PollStateChanged::class, fn ($e) => $e->pollId === $new->id && $e->state === 'draft' && $e->open === false);

    Livewire::actingAs($this->host)->test(UpdatePoll::class, ['poll' => $new])->set('state', 'live')->call('submitForm');
    Event::assertDispatched(PollStateChanged::class, fn ($e) => $e->pollId === $new->id && $e->state === 'live' && $e->open === true);

    $this->actingAs($this->host)->delete(route('voting.destroy', $new));
    Event::assertDispatched(PollStateChanged::class, fn ($e) => $e->pollId === $new->id && $e->deleted === true && $e->open === false);
});

test('an expired live poll closed by the index is broadcast as closed', function () {
    Event::fake([PollStateChanged::class]);
    $expired = Poll::factory()->create(['state' => 'live', 'end_time' => now()->subMinute()]);

    $this->actingAs($this->leader)->get(route('voting.index'))->assertOk();

    Event::assertDispatched(PollStateChanged::class, fn ($e) => $e->pollId === $expired->id && $e->state === 'closed');
    expect(AuditEvent::where('action', 'poll.close')->where('subject_id', (string) $expired->id)->whereNull('actor_id')->exists())->toBeTrue();
});

test('poll minutes submitted as text still set a future end time', function () {
    Livewire::actingAs($this->host)->test(PollForm::class)
        ->set('title', 'String minutes')->set('description', 'Where')->set('end_time', '30')->set('state', 'live')->set('options', ['A', 'B'])
        ->call('submitForm')->assertHasNoErrors()->assertRedirect(route('voting.index'));
    $poll = Poll::where('title', 'String minutes')->first();
    expect($poll)->not->toBeNull()
        ->and($poll->end_time->greaterThan(now()->addMinutes(25)))->toBeTrue()
        ->and($poll->end_time->lessThan(now()->addMinutes(35)))->toBeTrue();

    Livewire::actingAs($this->host)->test(UpdatePoll::class, ['poll' => $poll])
        ->set('end_time', '15')->call('submitForm')->assertHasNoErrors()->assertRedirect(route('voting.index'));
    $updated = $poll->fresh()->end_time;
    expect($updated->greaterThan(now()->addMinutes(10)))->toBeTrue()
        ->and($updated->lessThan(now()->addMinutes(20)))->toBeTrue();

    $this->actingAs($this->host)->post(route('voting.store'), [
        'title' => 'Posted minutes', 'description' => 'd', 'end_time' => '12', 'state' => 'live', 'options' => ['a'],
    ])->assertRedirect(route('voting.index'));
    $posted = Poll::where('title', 'Posted minutes')->first();
    expect($posted->end_time->greaterThan(now()->addMinutes(8)))->toBeTrue()
        ->and($posted->end_time->lessThan(now()->addMinutes(16)))->toBeTrue();
});

test('the polls channel admits anyone with view and refuses a user with no grant', function () {
    useReverb();
    $nobody = User::factory()->withoutRole()->create();
    $reader = User::factory()->withoutRole()->create();
    $reader->grantRole('read-only', $this->gaul);
    $auth = ['channel_name' => 'private-polls', 'socket_id' => '123.456'];

    $this->actingAs($nobody)->post('/broadcasting/auth', $auth)->assertForbidden();
    $this->actingAs($reader)->post('/broadcasting/auth', $auth)->assertOk()->assertJsonStructure(['auth']);
    $this->actingAs($this->leader)->post('/broadcasting/auth', $auth)->assertOk();
});

test('an anonymous visitor cannot subscribe to the polls channel', function () {
    useReverb();

    $this->post('/broadcasting/auth', ['channel_name' => 'private-polls', 'socket_id' => '1.2'])->assertRedirect();
});

test('other private channels are not opened to listeners', function () {
    useReverb();

    $this->actingAs($this->leader)->post('/broadcasting/auth', ['channel_name' => 'private-App.Models.User.'.$this->host->id, 'socket_id' => '1.2'])->assertForbidden();
});

test('with broadcasting off the poll page polls and ships no live config', function () {
    config(['olym.live.enabled' => false, 'olym.live.poll_seconds' => 7]);

    Livewire::actingAs($this->leader)->test(VotePoll::class, ['poll' => $this->poll])->assertSeeHtml('wire:poll.7s');
    $this->actingAs($this->leader)->get(route('voting.show', $this->poll))->assertOk()->assertDontSee('OLYM_LIVE');
});

test('with a live broadcaster the page listens instead of polling every few seconds and ships the public key only', function () {
    useReverb();
    config(['olym.live.poll_seconds' => 9, 'broadcasting.connections.reverb.secret' => 'topsecret']);

    Livewire::actingAs($this->leader)->test(VotePoll::class, ['poll' => $this->poll])->assertDontSeeHtml('wire:poll')->assertSeeHtml('olymLiveConnected');
    $this->actingAs($this->leader)->get(route('voting.show', $this->poll))->assertOk()->assertSee('OLYM_LIVE')->assertDontSee('topsecret');
});

test('the vote component listens to the polls channel events', function () {
    $listeners = (new ReflectionClass(VotePoll::class))->getMethod('liveUpdate')->getAttributes();
    $names = array_map(fn ($a) => $a->getArguments()[0], $listeners);

    expect($names)->toContain('echo-private:polls,.VoteChanged')->toContain('echo-private:polls,.PollStateChanged');
});

test('the live tally re-reads the database on a pushed event', function () {
    $component = Livewire::actingAs($this->leader)->test(VotePoll::class, ['poll' => $this->poll]);
    $this->actingAs($this->rival)->post(route('vote', $this->opts[1]->id));

    $component->dispatch('echo-private:polls,.VoteChanged', poll_id: $this->poll->id)->assertSeeInOrder([$this->opts[1]->name, '1']);
});

test('a dead broadcaster never breaks voting or poll management', function () {
    useReverb('127.0.0.1', 1);

    $this->actingAs($this->leader)->post(route('vote', $this->opts[0]->id))->assertSessionHas('success');
    expect($this->opts[0]->fresh()->votes)->toBe(1);

    $this->actingAs($this->host)->post(route('voting.store'), ['title' => 'T', 'description' => 'd', 'end_time' => 5, 'state' => 'live', 'options' => ['a']])->assertRedirect(route('voting.index'));
    expect(Poll::where('title', 'T')->exists())->toBeTrue();
});

test('the voting pages render with the null and log broadcasters', function (string $driver) {
    config(['broadcasting.default' => $driver, 'olym.live.enabled' => false]);

    $this->actingAs($this->leader)->get(route('voting.show', $this->poll))->assertOk();
    $this->actingAs($this->leader)->get(route('voting.index'))->assertOk();
    $this->actingAs($this->leader)->post(route('vote', $this->opts[0]->id))->assertSessionHas('success');
})->with(['null', 'log']);

test('polls are tournament-wide: a delegation-full holder on one delegation cannot manage them', function () {
    $single = User::factory()->withoutRole()->create();
    $single->grantRole('delegation-full', $this->gaul);
    $body = ['title' => 'T', 'description' => 'd', 'end_time' => 5, 'state' => 'live', 'options' => ['a']];

    $this->actingAs($single)->post(route('voting.store'), $body)->assertForbidden();
    $this->actingAs($single)->delete(route('voting.destroy', $this->poll))->assertForbidden();
    $this->actingAs($single)->get(route('voting.edit', $this->poll))->assertForbidden();
    $this->actingAs($single)->get(route('createPoll'))->assertForbidden();
    $this->actingAs($single)->get(route('voting.index'))->assertOk()->assertDontSee('Manage Poll')->assertDontSee('Create Poll');
    expect(Poll::count())->toBe(1);

    $global = User::factory()->withoutRole()->create();
    $global->grantRole('delegation-full');
    $this->actingAs($global)->post(route('voting.store'), $body)->assertRedirect(route('voting.index'));
    $this->actingAs($global)->get(route('voting.edit', $this->poll))->assertOk();
});

test('the poll forms refuse a single-delegation holder and accept a global one', function () {
    $single = User::factory()->withoutRole()->create();
    $single->grantRole('delegation-full', $this->gaul);
    $global = User::factory()->withoutRole()->create();
    $global->grantRole('delegation-full');

    Livewire::actingAs($single)->test(PollForm::class)->set('title', 'T')->set('description', 'd')->set('end_time', 5)->set('state', 'live')->set('options', ['a'])->call('submitForm')->assertForbidden();
    Livewire::actingAs($single)->test(UpdatePoll::class, ['poll' => $this->poll])->call('submitForm')->assertForbidden();
    expect(Poll::count())->toBe(1);

    Livewire::actingAs($global)->test(UpdatePoll::class, ['poll' => $this->poll])->call('submitForm')->assertHasNoErrors()->assertRedirect(route('voting.index'));
});

test('the listing offers poll management to a global holder', function () {
    $this->actingAs($this->host)->get(route('voting.index'))->assertOk()->assertSee('Manage Poll');
});

test('votes are audited with the delegation and the option', function () {
    $this->actingAs($this->leader)->post(route('vote', $this->opts[0]->id));
    $this->actingAs($this->leader)->post(route('vote', $this->opts[1]->id));
    $this->actingAs($this->leader)->post(route('unvote', $this->opts[1]->id));

    $rows = AuditEvent::where('subject_type', 'vote')->orderBy('id')->get();
    expect($rows->pluck('action')->all())->toBe(['vote.cast', 'vote.change', 'vote.withdraw'])
        ->and($rows->pluck('delegation_id')->unique()->all())->toBe([$this->gaul->id])
        ->and($rows->pluck('subject_id')->unique()->all())->toBe([(string) $this->poll->id])
        ->and($rows[0]->after)->toBe(['option_id' => $this->opts[0]->id])
        ->and($rows[1]->before)->toBe(['option_id' => $this->opts[0]->id])
        ->and($rows[1]->after)->toBe(['option_id' => $this->opts[1]->id])
        ->and($rows[2]->before)->toBe(['option_id' => $this->opts[1]->id])
        ->and($rows[2]->actor_id)->toBe($this->leader->id);
});

test('refused votes leave no audit row', function () {
    $this->actingAs($this->leader)->post(route('vote', $this->opts[0]->id));
    $this->actingAs($this->leader)->post(route('vote', $this->opts[0]->id));
    $this->actingAs($this->leader)->post(route('unvote', $this->opts[1]->id));

    expect(AuditEvent::where('subject_type', 'vote')->count())->toBe(1);
});

test('poll create, open, close and delete are audited', function () {
    Livewire::actingAs($this->host)->test(PollForm::class)
        ->set('title', 'Venue')->set('description', 'Where')->set('end_time', 30)->set('state', 'draft')->set('options', ['A', 'B'])->call('submitForm');
    $poll = Poll::where('title', 'Venue')->first();

    Livewire::actingAs($this->host)->test(UpdatePoll::class, ['poll' => $poll])->set('state', 'live')->call('submitForm');
    Livewire::actingAs($this->host)->test(UpdatePoll::class, ['poll' => $poll->fresh()])->set('state', 'closed')->call('submitForm');
    $this->actingAs($this->host)->delete(route('voting.destroy', $poll));

    $actions = AuditEvent::where('subject_type', 'poll')->where('subject_id', (string) $poll->id)->orderBy('id')->pluck('action')->all();
    expect($actions)->toBe(['poll.create', 'poll.update', 'poll.open', 'poll.update', 'poll.close', 'poll.delete']);
    expect(AuditEvent::where('action', 'poll.create')->first()->after)->toMatchArray(['title' => 'Venue', 'state' => 'draft', 'options' => ['A', 'B']]);
});

test('a poll created through the form post is audited too', function () {
    $this->actingAs($this->host)->post(route('voting.store'), ['title' => 'T', 'description' => 'd', 'end_time' => 5, 'state' => 'live', 'options' => ['a']]);

    expect(AuditEvent::where('action', 'poll.create')->count())->toBe(1);
});
