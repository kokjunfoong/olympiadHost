<?php

use App\Livewire\UpdatePoll;
use App\Models\Option;
use App\Models\Poll;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->user = User::factory()->create(['role_id' => 4]);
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

test('a user gets one vote per poll, and can switch by unvoting first', function () {
    [, $opts] = pollWith();
    $this->actingAs($this->user);

    $this->post(route('vote', $opts[0]->id))->assertSessionHas('success');
    $this->post(route('vote', $opts[1]->id))->assertSessionHas('error', 'You have already voted in this poll!');
    expect($opts[1]->refresh()->votes)->toBe(0);

    $this->post(route('unvote', $opts[0]->id))->assertSessionHas('success');
    $this->post(route('vote', $opts[1]->id))->assertSessionHas('success');
    expect($opts[0]->refresh()->votes)->toBe(0)->and($opts[1]->refresh()->votes)->toBe(1);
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
    expect($opts[0]->refresh()->hasVoted($this->user->id))->toBeTrue();
});

test('voter ids match exactly, so user 1 is not mistaken for user 11', function () {
    [, $opts] = pollWith();
    $opts[0]->update(['voter_id' => '11,21']);

    expect($opts[0]->hasVoted(1))->toBeFalse()
        ->and($opts[0]->hasVoted(11))->toBeTrue()
        ->and($opts[0]->hasVoted('21'))->toBeTrue();
});

test('the edit poll form starts with the minutes remaining', function () {
    $admin = User::factory()->create(['role_id' => 2]);
    [$poll] = pollWith(['end_time' => now()->addMinutes(30)]);

    Livewire::actingAs($admin)->test(UpdatePoll::class, ['poll' => $poll])
        ->assertSet('end_time', fn ($m) => $m >= 29 && $m <= 30);
});
