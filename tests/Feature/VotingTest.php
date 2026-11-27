<?php

use App\Livewire\VotePoll;
use App\Models\Delegation;
use App\Models\Option;
use App\Models\Poll;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    Delegation::factory()->create(['name' => 'Gaul']);
    Delegation::factory()->create(['name' => 'Rome']);
    $this->user = User::factory()->create(['role_id' => 4, 'team' => 'Gaul']);
    $this->poll = Poll::factory()->create();
    $this->opts = Option::factory()->count(2)->create(['poll_id' => $this->poll->id]);
});

test('a user can vote for an option', function () {
    $option = $this->opts[0];

    $this->actingAs($this->user)->from('/voting/' . $this->poll->id)
        ->post(route('vote', $option->id))
        ->assertRedirect('/voting/' . $this->poll->id)
        ->assertSessionHas('success');

    $option->refresh();
    expect($option->votes)->toBe(1);
});

test('voting twice for the same option is not double counted', function () {
    $option = $this->opts[0];

    $this->actingAs($this->user)->post(route('vote', $option->id));
    $this->actingAs($this->user)->post(route('vote', $option->id))
        ->assertSessionHas('error');

    expect($option->fresh()->votes)->toBe(1);
});

test('several delegations each count once', function () {
    $option = $this->opts[0];
    $other = User::factory()->create(['role_id' => 4, 'team' => 'Rome']);

    $this->actingAs($this->user)->post(route('vote', $option->id));
    $this->actingAs($other)->post(route('vote', $option->id));

    expect($option->fresh()->votes)->toBe(2);
});

test('a user can unvote and the count drops', function () {
    $option = $this->opts[0];
    $other = User::factory()->create(['role_id' => 4, 'team' => 'Rome']);

    $this->actingAs($this->user)->post(route('vote', $option->id));
    $this->actingAs($other)->post(route('vote', $option->id));
    $this->actingAs($this->user)->post(route('unvote', $option->id))
        ->assertSessionHas('success');

    $option->refresh();
    expect($option->votes)->toBe(1);
});

test('unvoting without a vote is rejected and changes nothing', function () {
    $option = $this->opts[0];

    $this->actingAs($this->user)->post(route('unvote', $option->id))
        ->assertSessionHas('error');

    expect($option->fresh()->votes)->toBe(0);
});

test('voting on a missing option reports an error', function () {
    $this->actingAs($this->user)->post(route('vote', 9999))
        ->assertSessionHas('error');
});

test('the poll page renders its options through the livewire component', function () {
    $this->actingAs($this->user)->get(route('voting.show', $this->poll))
        ->assertOk()
        ->assertSee($this->opts[0]->name);

    Livewire::actingAs($this->user)
        ->test(VotePoll::class, ['poll' => $this->poll])
        ->assertSee($this->poll->title)
        ->assertSee($this->opts[1]->name);
});

test('index closes live polls whose end time has passed', function () {
    $expired = Poll::factory()->create(['state' => 'live', 'end_time' => now()->subMinute()]);
    $running = Poll::factory()->create(['state' => 'live', 'end_time' => now()->addHour()]);
    $draft = Poll::factory()->create(['state' => 'draft', 'end_time' => now()->subDay()]);

    $this->actingAs($this->user)->get(route('voting.index'))->assertOk();

    expect($expired->fresh()->state)->toBe('closed');
    expect($running->fresh()->state)->toBe('live');
    expect($draft->fresh()->state)->toBe('draft');
});

test('a poll can be created with options and a valid state', function () {
    // Creating polls needs manage-polls now; examiners only vote.
    $this->user = User::factory()->create(['role_id' => 2]);

    $this->actingAs($this->user)->post(route('voting.store'), [
        'title' => 'Lunch',
        'description' => 'Pick one',
        'end_time' => 30,
        'state' => 'live',
        'options' => ['Pizza', 'Soup'],
    ])->assertRedirect(route('voting.index'));

    $poll = Poll::where('title', 'Lunch')->first();
    expect($poll->options()->pluck('name')->all())->toBe(['Pizza', 'Soup']);

    $this->actingAs($this->user)->post(route('voting.store'), [
        'title' => 'Bad', 'description' => 'x', 'end_time' => 30,
        'state' => 'archived', 'options' => ['A'],
    ])->assertSessionHasErrors('state');
});
