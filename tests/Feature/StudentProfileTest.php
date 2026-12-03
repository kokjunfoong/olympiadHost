<?php

use App\Models\Delegation;
use App\Models\Student;
use App\Models\User;
use App\Support\Audit;
use App\Support\Results\ResultsBoard;
use App\Support\Results\ResultsExport;
use App\Support\Results\ResultsPublication;

function profileWorld(): object
{
    $w = new stdClass;
    $w->d1 = Delegation::factory()->create(['name' => 'Alpha Land', 'country_code' => 'MYS']);
    $w->d2 = Delegation::factory()->create(['name' => 'Beta Land', 'country_code' => 'FRA']);
    $w->host = User::factory()->create(['role_id' => 1]);
    $w->lead1 = User::factory()->withoutRole()->create();
    $w->lead1->grantRole('leader', $w->d1);
    $w->lead2 = User::factory()->withoutRole()->create();
    $w->lead2->grantRole('leader', $w->d2);
    $w->s1 = Student::factory()->create(['delegation_id' => $w->d1->id, 'name' => 'Alice Alpha', 'school' => 'Alpha High']);
    $w->s2 = Student::factory()->create(['delegation_id' => $w->d2->id, 'name' => 'Bob Beta', 'school' => 'Beta High']);

    return $w;
}

it('validates the profile and defaults the country to the delegation\'s', function () {
    $w = profileWorld();
    $post = fn (array $extra) => $this->actingAs($w->lead1)->post(route('student.store'), ['delegation_id' => $w->d1->id] + $extra);

    $post(['name' => ''])->assertSessionHasErrors('name');
    $post(['name' => 'X', 'age' => 9])->assertSessionHasErrors('age');
    $post(['name' => 'X', 'age' => 26])->assertSessionHasErrors('age');
    $post(['name' => 'X', 'school' => str_repeat('s', 121)])->assertSessionHasErrors('school');
    $post(['name' => 'X', 'country' => 'ZZZ'])->assertSessionHasErrors('country');

    $post(['name' => 'Carol Made-up', 'age' => 17, 'school' => 'Some School'])->assertRedirect(route('students.index'));
    $s = Student::where('name', 'Carol Made-up')->firstOrFail();
    expect($s->country)->toBe('MYS')->and($s->age)->toBe(17)->and($s->school)->toBe('Some School');

    $post(['name' => 'Dan Made-up', 'country' => 'jpn'])->assertRedirect();
    expect(Student::where('name', 'Dan Made-up')->value('country'))->toBe('JPN');

    $post(['name' => 'Eve Korea', 'country' => 'KOR'])->assertRedirect();
    expect(Student::where('name', 'Eve Korea')->value('country'))->toBe('KOR');
});

it('lets only the host and the student\'s own leader write a profile', function () {
    $w = profileWorld();
    $edit = ['name' => 'Alice Renamed', 'age' => 16, 'school' => 'New School', 'country' => 'MYS'];

    $this->actingAs($w->lead2)->get(route('students.edit', $w->s1))->assertForbidden();
    $this->actingAs($w->lead2)->put(route('students.update', $w->s1), $edit)->assertForbidden();
    $this->actingAs($w->lead2)->post(route('student.store'), ['delegation_id' => $w->d1->id, 'name' => 'Ghost'])->assertForbidden();
    $stranger = User::factory()->withoutRole()->create();
    $this->actingAs($stranger)->get(route('student.create'))->assertForbidden();
    expect(Student::where('name', 'Ghost')->exists())->toBeFalse()->and($w->s1->fresh()->name)->toBe('Alice Alpha');

    $this->actingAs($w->lead1)->get(route('students.edit', $w->s1))->assertOk();
    $this->actingAs($w->lead1)->put(route('students.update', $w->s1), $edit)->assertRedirect(route('students.show', $w->s1));
    expect($w->s1->fresh()->name)->toBe('Alice Renamed');
    $this->actingAs($w->host)->put(route('students.update', $w->s2), $edit)->assertRedirect();
    expect($w->s2->fresh()->school)->toBe('New School');
});

it('shows the profile to the host and own delegation only before publishing, and to all after', function () {
    $w = profileWorld();

    $this->actingAs($w->lead1)->get(route('students.show', $w->s1))->assertOk()->assertSee('Alice Alpha')->assertSee('Alpha High');
    $this->actingAs($w->host)->get(route('students.show', $w->s2))->assertOk()->assertSee('Bob Beta');
    $this->actingAs($w->lead1)->get(route('students.show', $w->s2))->assertNotFound();
    $list = $this->actingAs($w->lead1)->get(route('students.index'))->assertOk();
    $list->assertSee('Alice Alpha')->assertDontSee($w->s2->serialNo)->assertDontSee('Bob Beta');
    $this->actingAs($w->host)->get(route('students.index'))->assertSee('Alice Alpha')->assertSee('Bob Beta');
    $this->actingAs($w->host)->get(route('students.index', ['delegation' => $w->s2->delegation_id]))->assertSee('Bob Beta')->assertDontSee('Alice Alpha');

    Audit::record(ResultsPublication::PUBLISH, 'results', null, null, [], ['published' => true], null, $w->host);
    expect(ResultsPublication::isPublished())->toBeTrue();

    $this->actingAs($w->lead1)->get(route('students.show', $w->s2))->assertOk()->assertSee('Bob Beta');
    $this->actingAs($w->lead1)->get(route('students.index'))->assertSee('Alice Alpha')->assertDontSee('Bob Beta');
});

it('hides other delegations\' names in the results page, csv and pdf until published', function () {
    $w = profileWorld();

    $board = ResultsBoard::build($w->lead1);
    expect(array_column($board['rows'], 'name'))->toBe(['Alice Alpha']);
    $csv = $this->actingAs($w->lead1)->get(route('results.csv'))->assertOk()->getContent();
    expect($csv)->toContain('Alice Alpha')->not->toContain('Bob Beta');
    $this->actingAs($w->lead1)->get(route('results.index'))->assertOk()->assertSee('Alice Alpha')->assertDontSee('Bob Beta');
    $this->actingAs($w->lead1)->get(route('results.pdf'))->assertOk();

    Audit::record(ResultsPublication::PUBLISH, 'results', null, null, [], ['published' => true], null, $w->host);

    expect(ResultsExport::csv(ResultsBoard::build($w->lead1)))->toContain('Bob Beta');
    $this->actingAs($w->lead1)->get(route('results.index'))->assertSee('Bob Beta');
});

it('gives factory students a made-up profile in their delegation\'s country', function () {
    $d = Delegation::factory()->create(['country_code' => 'JPN']);
    $s = Student::factory()->create(['delegation_id' => $d->id]);

    expect($s->age)->toBeBetween(15, 19)->and($s->school)->not->toBeEmpty()->and($s->country)->toBe('JPN');
});
