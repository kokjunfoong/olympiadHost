<?php

use App\Livewire\UpdatePoll;
use App\Models\Delegation;
use App\Models\Option;
use App\Models\Poll;
use App\Models\User;
use App\Models\Vote;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    $this->gaul = Delegation::factory()->create(['name' => 'Gaul']);
    $this->user = User::factory()->create(['role_id' => 4, 'team' => 'Gaul']);
});

function pollWith(array $attrs = []): array
{
    $poll = Poll::factory()->create($attrs);
    $opts = Option::factory()->count(2)->create(['poll_id' => $poll->id]);

    return [$poll, $opts];
}

test('votes are refused unless the poll is live and not past its end time', function (array $attrs) {
    [, $opts] = pollWith($attrs);

    $this->actingAs($this->user)->post(route('vote', $opts[0]->id))
        ->assertSessionHas('error', 'This poll is not open for voting.');

    expect($opts[0]->refresh()->votes)->toBe(0);
})->with([
    'draft' => [['state' => 'draft']],
    'closed' => [['state' => 'closed']],
    'expired live' => [['state' => 'live', 'end_time' => now()->subMinute()]],
]);

test('a live poll with no end time accepts votes', function () {
    [, $opts] = pollWith(['end_time' => null]);

    $this->actingAs($this->user)->post(route('vote', $opts[0]->id))->assertSessionHas('success');
    expect($opts[0]->refresh()->votes)->toBe(1);
});

test('a delegation has one vote per poll and can move it to another option', function () {
    [, $opts] = pollWith();
    $this->actingAs($this->user);

    $this->post(route('vote', $opts[0]->id))->assertSessionHas('success');
    $this->post(route('vote', $opts[0]->id))->assertSessionHas('error');
    expect($opts[0]->refresh()->votes)->toBe(1);

    $this->post(route('vote', $opts[1]->id))->assertSessionHas('success');
    expect($opts[0]->refresh()->votes)->toBe(0)->and($opts[1]->refresh()->votes)->toBe(1)
        ->and(Vote::count())->toBe(1);
});

test('a vote in one poll does not block voting in another', function () {
    [, $a] = pollWith();
    [, $b] = pollWith();
    $this->actingAs($this->user);

    $this->post(route('vote', $a[0]->id))->assertSessionHas('success');
    $this->post(route('vote', $b[0]->id))->assertSessionHas('success');
});

test('unvoting on a closed poll is refused and keeps the vote', function () {
    [$poll, $opts] = pollWith();
    $this->actingAs($this->user)->post(route('vote', $opts[0]->id));
    $poll->update(['state' => 'closed']);

    $this->post(route('unvote', $opts[0]->id))->assertSessionHas('error', 'This poll is not open for voting.');
    expect($opts[0]->refresh()->votes)->toBe(1);
});

test('a second member of the delegation sees its vote and changes it instead of adding one', function () {
    [$poll, $opts] = pollWith();
    $mate = User::factory()->create(['role_id' => 3, 'team' => 'Gaul']);
    $this->actingAs($this->user)->post(route('vote', $opts[0]->id))->assertSessionHas('success');

    $this->actingAs($mate)->post(route('vote', $opts[0]->id))->assertSessionHas('error');
    $this->post(route('vote', $opts[1]->id))->assertSessionHas('success');

    expect(Vote::where('poll_id', $poll->id)->count())->toBe(1)
        ->and($opts[0]->refresh()->votes)->toBe(0)->and($opts[1]->refresh()->votes)->toBe(1)
        ->and(Vote::first()->user_id)->toBe($mate->id);
    $this->actingAs($this->user)->get(route('voting.show', $poll))->assertSee('cast by '.$mate->name);

    $this->post(route('unvote', $opts[1]->id))->assertSessionHas('success');
    expect(Vote::count())->toBe(0);
});

test('the database refuses a second vote of one delegation in a poll', function () {
    [$poll, $opts] = pollWith();
    Vote::create(['poll_id' => $poll->id, 'option_id' => $opts[0]->id, 'delegation_id' => $this->gaul->id, 'user_id' => $this->user->id]);

    expect(fn () => Vote::create(['poll_id' => $poll->id, 'option_id' => $opts[1]->id, 'delegation_id' => $this->gaul->id, 'user_id' => $this->user->id]))
        ->toThrow(UniqueConstraintViolationException::class);
});

test('a lost race on the unique index reports an error and keeps the winner\'s vote', function () {
    [$poll, $opts] = pollWith();
    $mate = User::factory()->create(['role_id' => 3, 'team' => 'Gaul']);
    $raced = false;

    // The other member's insert lands right after this request read "no vote yet".
    DB::listen(function ($query) use (&$raced, $poll, $opts) {
        if (! $raced && str_starts_with($query->sql, 'select') && str_contains($query->sql, '"votes"')) {
            $raced = true;
            DB::table('votes')->insert(['poll_id' => $poll->id, 'option_id' => $opts[1]->id, 'delegation_id' => $this->gaul->id, 'user_id' => $this->user->id, 'created_at' => now(), 'updated_at' => now()]);
        }
    });

    $this->actingAs($mate)->post(route('vote', $opts[0]->id))->assertSessionHas('error');
    expect($raced)->toBeTrue()
        ->and(Vote::where('poll_id', $poll->id)->count())->toBe(1)
        ->and(Vote::first()->option_id)->toBe($opts[1]->id);
});

test('the host and accounts with no delegation have no vote', function (int $role) {
    [, $opts] = pollWith();
    $user = User::factory()->create(['role_id' => $role]);

    $this->actingAs($user)->post(route('vote', $opts[0]->id))->assertSessionHas('error');
    expect(Vote::count())->toBe(0);
})->with(['host' => [1], 'admin' => [2], 'leader without team' => [3]]);

test('a vote cannot be cast for another delegation by naming it', function () {
    [$poll, $opts] = pollWith();
    $other = Delegation::factory()->create(['name' => 'Rome']);

    $this->actingAs($this->user)->post(route('vote', $opts[0]->id), ['delegation_id' => $other->id])->assertSessionHas('success');
    expect(Vote::first()->delegation_id)->toBe($this->gaul->id);
});

test('the edit poll form starts with the minutes remaining', function () {
    $admin = User::factory()->create(['role_id' => 2]);
    [$poll] = pollWith(['end_time' => now()->addMinutes(30)]);

    Livewire::actingAs($admin)->test(UpdatePoll::class, ['poll' => $poll])
        ->assertSet('end_time', fn ($m) => $m >= 29 && $m <= 30);
});
