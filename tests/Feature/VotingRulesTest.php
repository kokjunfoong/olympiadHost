<?php

use App\Livewire\UpdatePoll;
use App\Models\AuditEvent;
use App\Models\Delegation;
use App\Models\Option;
use App\Models\Poll;
use App\Models\User;
use App\Models\Vote;
use App\Support\LeaderGrantRefused;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    $this->gaul = Delegation::factory()->create(['name' => 'Gaul']);
    $this->user = User::factory()->create(['role_id' => 3, 'team' => 'Gaul']);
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
        $votesTable = str_contains($query->sql, '"votes"') || str_contains($query->sql, '`votes`');
        if (! $raced && str_starts_with($query->sql, 'select') && $votesTable) {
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

    $this->actingAs($user)->post(route('vote', $opts[0]->id))->assertForbidden();
    expect(Vote::count())->toBe(0);
})->with(['host' => [1], 'admin' => [2], 'leader without team' => [3]]);

test('only the leader votes: other members of the delegation are refused', function (string $bundle) {
    [, $opts] = pollWith();
    $member = User::factory()->withoutRole()->create();
    $member->grantRole($bundle, $this->gaul);

    $this->actingAs($member)->post(route('vote', $opts[0]->id))->assertForbidden();
    $this->actingAs($member)->get(route('voting.show', $opts[0]->poll_id))->assertOk()->assertSee(__('voting.leader_only'));
    expect(Vote::count())->toBe(0);
})->with(['examiner', 'participant', 'delegation-full', 'admin', 'translator']);

test('vote is never granted on its own', function () {
    $user = User::factory()->withoutRole()->create();

    expect(fn () => $user->grantPermission('vote', $this->gaul))->toThrow(InvalidArgumentException::class)
        ->and($user->votingDelegationId())->toBeNull();
});

test('an account leads at most one delegation and never globally', function () {
    $rome = Delegation::factory()->create(['name' => 'Rome']);
    $leader = User::factory()->withoutRole()->create();
    $leader->grantRole('leader', $this->gaul);
    $leader->grantRole('leader', $this->gaul); // the same delegation again is a no-op, not a second one

    expect(fn () => $leader->grantRole('leader', $rome))->toThrow(LeaderGrantRefused::class)
        ->and(fn () => User::factory()->withoutRole()->create()->grantRole('leader'))->toThrow(LeaderGrantRefused::class)
        ->and($leader->fresh()->leaderDelegationIds())->toBe([$this->gaul->id])
        ->and($leader->fresh()->votingDelegationId())->toBe($this->gaul->id);

    // Other bundles on a second delegation stay allowed; they carry no vote.
    $leader->grantRole('examiner', $rome);
    expect($leader->fresh()->votingDelegationId())->toBe($this->gaul->id);
});

test('the grants page refuses a second leader delegation with a message and no audit row', function () {
    $rome = Delegation::factory()->create(['name' => 'Rome']);
    $host = User::factory()->create(['role_id' => 1]);

    $this->actingAs($host)->post(route('users.grants.store', $this->user), ['role' => 'leader', 'delegation_id' => $rome->id])
        ->assertRedirect(route('users.grants', $this->user))->assertSessionHasErrors('role');
    $this->actingAs($host)->post(route('users.grants.store', $this->user), ['role' => 'leader'])->assertSessionHasErrors('role');

    expect($this->user->fresh()->leaderDelegationIds())->toBe([$this->gaul->id])
        ->and(AuditEvent::where('action', 'grant.add')->where('subject_id', $this->user->id)->count())->toBe(0);
});

test('an account left leading two delegations by old data has no vote rather than a guessed one', function () {
    $rome = Delegation::factory()->create(['name' => 'Rome']);
    [, $opts] = pollWith();
    $leaderRole = DB::table(config('permission.table_names.roles'))->where('name', 'leader')->whereNull('team_id')->value('id');
    DB::table(config('permission.table_names.model_has_roles'))->insert(['role_id' => $leaderRole, 'model_type' => User::class, 'model_id' => $this->user->id, 'team_id' => $rome->id]);
    $this->user->forgetGrants();

    expect($this->user->votingDelegationId())->toBeNull();
    $this->actingAs($this->user)->post(route('vote', $opts[0]->id))->assertSessionHas('error');
    expect(Vote::count())->toBe(0);
});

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

test('editing a poll keeps the votes on options that stay', function () {
    $admin = User::factory()->create(['role_id' => 2]);
    [$poll, $opts] = pollWith(['end_time' => now()->addHour()]);
    $this->actingAs($this->user)->post(route('vote', $opts[1]->id))->assertSessionHas('success');

    Livewire::actingAs($admin)->test(UpdatePoll::class, ['poll' => $poll])
        ->set('options.1', 'Renamed')->call('addOption')->set('options.2', 'New one')
        ->call('removeOption', 0)->set('end_time', 90)->call('submitForm')->assertHasNoErrors();

    expect($opts[1]->refresh()->name)->toBe('Renamed')->and($opts[1]->votes)->toBe(1)
        ->and(Option::find($opts[0]->id))->toBeNull()
        ->and($poll->options()->pluck('name')->all())->toBe(['Renamed', 'New one']);
});

test('a poll with no deadline opens with an empty end time and saves without one', function () {
    $admin = User::factory()->create(['role_id' => 2]);
    [$poll] = pollWith(['end_time' => now()->setYear(9999)]);

    Livewire::actingAs($admin)->test(UpdatePoll::class, ['poll' => $poll])
        ->assertSet('end_time', null)->call('submitForm')->assertHasNoErrors();
    expect($poll->refresh()->end_time)->toBeNull();

    Livewire::actingAs($admin)->test(UpdatePoll::class, ['poll' => $poll])
        ->set('end_time', Poll::MAX_MINUTES + 1)->call('submitForm')->assertHasErrors('end_time');
});

test('a poll refuses two options with the same name', function () {
    $admin = User::factory()->create(['role_id' => 2]);
    [$poll] = pollWith(['end_time' => now()->addHour()]);

    Livewire::actingAs($admin)->test(UpdatePoll::class, ['poll' => $poll])
        ->set('options', ['Opt A', 'opt a'])->set('optionIds', [null, null])->call('submitForm')->assertHasErrors('options.1');
});
