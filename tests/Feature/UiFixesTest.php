<?php

use App\Models\Delegation;
use App\Models\Option;
use App\Models\Poll;
use App\Models\Section;
use App\Models\Translation;
use App\Models\User;

function uiUser(int $role, ?string $team = null): User
{
    return User::factory()->create(['role_id' => $role, 'team' => $team]);
}

beforeEach(function () {
    $this->own = Delegation::factory()->create(['name' => 'Freedonia']);
    $this->other = Delegation::factory()->create(['name' => 'Sylvania']);
    Translation::factory()->create(['language' => 'Klingon', 'delegation_id' => $this->own->id]);
    Translation::factory()->create(['language' => 'Vulcan', 'delegation_id' => $this->other->id]);
});

test('translations list shows only the own delegation to a leader, case-insensitively', function () {
    $this->actingAs(uiUser(3, 'FREEDONIA'))->get(route('translation.index'))
        ->assertOk()->assertSee('Klingon')->assertDontSee('Vulcan');
});

test('translations list shows everything to admin and host', function (int $role) {
    $this->actingAs(uiUser($role))->get(route('translation.index'))
        ->assertOk()->assertSee('Klingon')->assertSee('Vulcan');
})->with([1, 2]);

test('translations list shows the empty state when nothing is visible', function () {
    $this->actingAs(uiUser(4, 'Nowhere'))->get(route('translation.index'))
        ->assertOk()->assertSee('No translations found')->assertDontSee('Klingon');
});

test('moderation index shows an empty state when there are no delegations', function () {
    // A delegation-less leader now holds global `view`, so they see every delegation;
    // the empty state is what a reader sees when there are none.
    Delegation::query()->delete();

    $this->actingAs(uiUser(3, 'Nowhere'))->get(route('moderation.index'))
        ->assertOk()->assertSee('No delegations available');
});

test('sections page links to real routes and gates delete', function () {
    $section = Section::factory()->create();

    $admin = $this->actingAs(uiUser(2))->get(route('sections.index'))->assertOk();
    $admin->assertSee(route('sections.show', $section), false)
        ->assertSee('>Delete<', false)
        ->assertDontSee("href=\"#'", false);

    $this->actingAs(uiUser(4))->get(route('sections.index'))
        ->assertOk()->assertSee(route('sections.show', $section), false)
        ->assertDontSee('>Delete<', false);
});

test('unauthorized page renders for guests', function () {
    $this->get('/unauthorized')->assertOk()->assertSee('not authorized');
});

test('create poll link is hidden from leaders and shown to admins', function () {
    $this->actingAs(uiUser(3))->get(route('voting.index'))
        ->assertOk()->assertDontSee(route('createPoll'), false);
    $this->actingAs(uiUser(2))->get(route('voting.index'))
        ->assertOk()->assertSee(route('createPoll'), false);
});

test('after voting the other options offer a change of vote and flashes render', function () {
    $user = uiUser(4, 'Freedonia');
    $poll = Poll::factory()->create();
    [$a, $b] = Option::factory()->count(2)->create(['poll_id' => $poll->id]);

    $this->actingAs($user)->post(route('vote', $a->id))->assertSessionHas('success');

    $page = $this->actingAs($user)->get(route('voting.show', $poll))->assertOk();
    $page->assertSee(route('unvote', $a->id), false)
        ->assertSee(route('vote', $b->id), false)->assertSee('Change vote');

    $this->actingAs($user)->withSession(['error' => 'You have already voted in this poll!'])
        ->get(route('voting.show', $poll))->assertSee('You have already voted in this poll!');
});

test('vote forms are hidden when the poll is closed', function () {
    $poll = Poll::factory()->create(['state' => 'closed']);
    $option = Option::factory()->create(['poll_id' => $poll->id]);

    $this->actingAs(uiUser(4))->get(route('voting.show', $poll))
        ->assertOk()->assertDontSee(route('vote', $option->id), false);
});

test('the layout renders success flashes on any page', function () {
    $this->actingAs(uiUser(4))->withSession(['success' => 'Marks saved'])
        ->get(route('sections.index'))->assertSee('Marks saved');
});

test('moderation marks page auto-ticks the row checkbox', function () {
    expect(file_get_contents(resource_path('views/moderation/show.blade.php')))
        ->toContain("querySelector('input[type=checkbox]').checked = true");
});

test('editor views call ClassicEditor.create once', function (string $view) {
    expect(substr_count(file_get_contents(resource_path("views/$view.blade.php")), '.create('))->toBe(1);
})->with(['questions/editor', 'additions/Header_editor', 'additions/Footer_editor']);
