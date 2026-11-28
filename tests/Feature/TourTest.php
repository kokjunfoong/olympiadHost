<?php

use App\Livewire\Tour;
use App\Models\Delegation;
use App\Models\User;
use App\Support\Tour\TourSteps;
use Database\Factories\QuestionFactory;
use Livewire\Livewire;

function tourIds(User $user): array
{
    return array_column(TourSteps::for($user), 'id');
}

function tourUsers(): array
{
    $d = Delegation::factory()->create();

    return [
        'host' => User::factory()->create(['role_id' => 1]),
        'admin' => User::factory()->create(['role_id' => 2]),
        'leader' => User::factory()->create(['role_id' => 3, 'team' => $d->code]),
        'readOnly' => User::factory()->readOnly()->create(),
    ];
}

test('each role gets its own steps, between 4 and 7', function () {
    $u = tourUsers();

    expect(tourIds($u['host']))->toBe(['welcome', 'content', 'delegations', 'users', 'results_publish', 'ai', 'profile'])
        ->and(tourIds($u['leader']))->toContain('translate', 'vote', 'moderation', 'results')
        ->not->toContain('content', 'users', 'ai', 'delegations')
        ->and(tourIds($u['readOnly']))->toBe(['welcome', 'results', 'browse', 'profile']);

    $sets = array_map(fn ($user) => implode(',', tourIds($user)), $u);
    expect(count(array_unique($sets)))->toBe(count($sets));
    foreach ($u as $user) {
        expect(count(TourSteps::for($user)))->toBeBetween(4, TourSteps::MAX);
    }
});

test('every step points only at a page its user can open', function () {
    foreach (tourUsers() as $role => $user) {
        foreach (TourSteps::for($user) as $step) {
            if ($step['route']) {
                $this->actingAs($user)->get(route($step['route']))->assertOk(" $role step {$step['id']} -> {$step['route']}");
            }
            expect($step['title'])->not->toBe('help.tour.'.$step['id'].'.title')->and($step['body'])->not->toBeEmpty();
        }
    }
});

test('a user with no grants gets no tour', function () {
    expect(TourSteps::for(User::factory()->withoutRole()->create()))->toBe([]);
});

test('the tour is rendered and started for a new user, then stays quiet once done', function () {
    $host = User::factory()->create(['role_id' => 1]);

    $this->actingAs($host)->get(route('dashboard'))->assertOk()->assertSee('Sections and questions')->assertSee('tour-restart', false)->assertSee('if (true)', false);
    $this->actingAs($host)->get(route('profile'))->assertSee('if (true)', false);
    $this->actingAs($host)->get(route('dashboard', ['locale' => 'fr']))->assertSee('if (true)', false);

    Livewire::actingAs($host)->test(Tour::class)->call('complete');
    $host->refresh();
    expect($host->needsTour())->toBeFalse()->and($host->tour_version)->toBe(1)->and($host->tour_completed_at)->not->toBeNull();
    $this->actingAs($host)->get(route('dashboard'))->assertSee('if (false)', false);
    $this->actingAs($host)->get(route('dashboard', ['locale' => 'fr']))->assertSee('if (false)', false);

    Livewire::actingAs($host)->test(Tour::class)->call('restart');
    expect($host->fresh()->needsTour())->toBeTrue();
    Livewire::actingAs($host)->test(Tour::class)->call('complete');
    expect($host->fresh()->needsTour())->toBeFalse();
});

test('completing is stored once and a version bump shows the tour again', function () {
    $user = User::factory()->create(['role_id' => 3]);
    Livewire::actingAs($user)->test(Tour::class)->call('complete');
    expect($user->fresh()->needsTour())->toBeFalse();

    config(['olym.tour_version' => 2]);
    expect($user->fresh()->needsTour())->toBeTrue();
});

test('restart clears the completion', function () {
    $user = User::factory()->create(['role_id' => 3]);
    $user->forceFill(['tour_version' => 1, 'tour_completed_at' => now()])->save();

    Livewire::actingAs($user)->test(Tour::class)->call('restart');

    $user->refresh();
    expect($user->needsTour())->toBeTrue()->and($user->tour_completed_at)->toBeNull();
});

test('a read-only user can complete and restart the tour but nothing else', function () {
    $user = User::factory()->readOnly()->create();

    Livewire::actingAs($user)->test(Tour::class)->call('complete');
    expect($user->fresh()->needsTour())->toBeFalse();
    Livewire::actingAs($user)->test(Tour::class)->call('restart');
    expect($user->fresh()->needsTour())->toBeTrue();

    Livewire::actingAs($user)->test(Tour::class)->call('delete')->assertForbidden();
    $this->actingAs($user)->post(route('comments.store', QuestionFactory::new()->create()->id))->assertForbidden();
});

test('the tour can only change the signed-in user', function () {
    $mine = User::factory()->create(['role_id' => 3]);
    $other = User::factory()->create(['role_id' => 3]);

    Livewire::actingAs($mine)->test(Tour::class)->call('complete');

    expect($other->fresh()->needsTour())->toBeTrue();
});

test('the tour markup is keyboard accessible and the profile page can restart it', function () {
    $user = User::factory()->create(['role_id' => 3]);

    $this->actingAs($user)->get(route('profile'))->assertOk()->assertSee('Restart tour')
        ->assertSee('role="dialog"', false)->assertSee('Skip tour')->assertSee('&times;', false)->assertSee("e.key === 'Escape'", false)->assertSee('ArrowRight', false);
});
