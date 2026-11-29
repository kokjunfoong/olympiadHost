<?php

use App\Models\Delegation;
use App\Models\Mark;
use App\Models\MarkModeration;
use App\Models\AuditEvent;
use App\Models\Question;
use App\Models\Section;
use App\Models\Student;
use App\Models\User;
use Database\Factories\QuestionFactory;

beforeEach(function () {
    $this->admin = User::factory()->create(['role_id' => 2]);
    $this->delegation = Delegation::factory()->create();
    $this->section = Section::factory()->create();
    $this->question = QuestionFactory::new()->create(['section_id' => $this->section->id]);
    $this->student = Student::factory()->create(['delegation_id' => $this->delegation->id]);
    $this->url = route('moderation.saveMarks', [$this->delegation->id, $this->section->id]);
});

test('valid marks are saved for a selected student', function () {
    $this->actingAs($this->admin)->post($this->url, [
        'students' => [$this->student->id],
        'marks' => [$this->student->id => [$this->question->id => '7.5']],
    ])->assertRedirect(route('moderation.show', [$this->delegation->id, $this->section->id]))
        ->assertSessionHas('success');

    $mark = Mark::where('student_id', $this->student->id)->where('question_id', $this->question->id)->first();
    expect((float) $mark->marks)->toBe(7.5);
});

test('saving again updates the mark instead of duplicating it', function () {
    $post = fn ($marks) => $this->actingAs($this->admin)->post($this->url, [
        'students' => [$this->student->id],
        'marks' => [$this->student->id => [$this->question->id => $marks]],
    ]);

    $post('3');
    $post('9');

    expect(Mark::count())->toBe(1);
    expect((float) Mark::first()->marks)->toBe(9.0);
});

test('non numeric marks are rejected and nothing is stored', function () {
    $this->actingAs($this->admin)->post($this->url, [
        'students' => [$this->student->id],
        'marks' => [$this->student->id => [$this->question->id => 'abc']],
    ])->assertSessionHasErrors('marks.' . $this->student->id . '.' . $this->question->id);

    expect(Mark::count())->toBe(0);
});

test('unknown student ids are rejected', function () {
    $this->actingAs($this->admin)->post($this->url, [
        'students' => [99999],
        'marks' => [99999 => [$this->question->id => '5']],
    ])->assertSessionHasErrors('students.0');

    expect(Mark::count())->toBe(0);
});

test('an empty submission reports that no students were selected', function () {
    $this->actingAs($this->admin)->post($this->url, [])
        ->assertRedirect(route('moderation.show', [$this->delegation->id, $this->section->id]))
        ->assertSessionHas('error', 'No students selected.');

    expect(Mark::count())->toBe(0);
});

test('marks of students that were not ticked are ignored', function () {
    $other = Student::factory()->create(['delegation_id' => $this->delegation->id]);

    $this->actingAs($this->admin)->post($this->url, [
        'students' => [$this->student->id],
        'marks' => [
            $this->student->id => [$this->question->id => '4'],
            $other->id => [$this->question->id => '8'],
        ],
    ]);

    expect(Mark::count())->toBe(1);
    expect(Mark::first()->student_id)->toBe($this->student->id);
});

test('a null mark is skipped', function () {
    $this->actingAs($this->admin)->post($this->url, [
        'students' => [$this->student->id],
        'marks' => [$this->student->id => [$this->question->id => null]],
    ])->assertSessionHas('success');

    expect(Mark::count())->toBe(0);
});

test('the moderation page lists the delegation students', function () {
    $this->actingAs($this->admin)
        ->get(route('moderation.show', [$this->delegation->id, $this->section->id]))
        ->assertOk()
        ->assertSee($this->student->serialNo);
});

test('a mark for a question outside the section is rejected and nothing is stored', function () {
    $otherSection = Section::factory()->create();
    $foreign = QuestionFactory::new()->create(['section_id' => $otherSection->id]);

    foreach ([$foreign->id, 999999] as $questionId) {
        $this->actingAs($this->admin)->post($this->url, [
            'students' => [$this->student->id],
            'marks' => [$this->student->id => [$this->question->id => '4', $questionId => '5']],
        ])->assertSessionHasErrors('marks');
    }

    expect(Mark::count())->toBe(0);
});

function modUsers(Delegation $d): array
{
    return [
        'examiner' => User::factory()->create(['role_id' => 4, 'team' => $d->name]),
        'host' => User::factory()->create(['role_id' => 1]),
    ];
}

function modPost($test, User $user, string $route, $d, $s, array $data = [])
{
    return $test->actingAs($user)->post(route($route, [$d->id, $s->id]), $data);
}

test('marks above the question maximum, below zero or off the half-point step are refused whole', function (string $mark) {
    $this->question->update(['max_marks' => 5]);
    $second = QuestionFactory::new()->create(['section_id' => $this->section->id, 'max_marks' => null]);

    $this->actingAs($this->admin)->post($this->url, [
        'students' => [$this->student->id],
        'marks' => [$this->student->id => [$this->question->id => $mark, $second->id => '3']],
    ])->assertSessionHasErrors('marks.'.$this->student->id.'.'.$this->question->id);

    expect(Mark::count())->toBe(0);
})->with(['above max' => '5.5', 'far above' => '99', 'negative' => '-1', 'quarter point' => '2.25', 'tiny fraction' => '0.1']);

test('the maximum itself, zero and half points are accepted; a question with no maximum refuses marks with a hint', function () {
    $this->question->update(['max_marks' => 5]);
    $open = QuestionFactory::new()->create(['section_id' => $this->section->id, 'max_marks' => null]);
    $post = fn ($marks) => $this->actingAs($this->admin)->post($this->url, ['students' => [$this->student->id], 'marks' => [$this->student->id => $marks]]);

    $post([$this->question->id => '5'])->assertSessionHasNoErrors();
    $post([$this->question->id => '4.5'])->assertSessionHasNoErrors();
    $post([$open->id => '0'])->assertSessionHasErrors('marks.'.$this->student->id.'.'.$open->id);
    $post([$open->id => '3'])->assertSessionHasErrors(['marks.'.$this->student->id.'.'.$open->id => __('moderation.set_max_first')]);
    $this->actingAs($this->admin)->get(route('moderation.show', [$this->delegation->id, $this->section->id]))->assertOk()->assertSee(__('moderation.set_max_first'));

    expect((float) Mark::where('question_id', $this->question->id)->value('marks'))->toBe(4.5)
        ->and(Mark::count())->toBe(1);
});

test('submitted marks lock the examiner out but not the host', function () {
    ['examiner' => $examiner, 'host' => $host] = modUsers($this->delegation);
    $data = fn ($v) => ['students' => [$this->student->id], 'marks' => [$this->student->id => [$this->question->id => $v]]];

    modPost($this, $examiner, 'moderation.saveMarks', $this->delegation, $this->section, $data('1'))->assertSessionHas('success');
    modPost($this, $examiner, 'moderation.submit', $this->delegation, $this->section)->assertSessionHas('success');
    expect(MarkModeration::stateOf($this->delegation->id, $this->section->id))->toBe('submitted');

    modPost($this, $examiner, 'moderation.saveMarks', $this->delegation, $this->section, $data('9'))->assertForbidden();
    expect((float) Mark::first()->marks)->toBe(1.0);

    modPost($this, $host, 'moderation.saveMarks', $this->delegation, $this->section, $data('2'))->assertSessionHas('success');
    expect((float) Mark::first()->marks)->toBe(2.0);
});

test('moderated marks are locked for everyone until the host unlocks them with a reason', function () {
    ['examiner' => $examiner, 'host' => $host] = modUsers($this->delegation);
    $data = fn ($v) => ['students' => [$this->student->id], 'marks' => [$this->student->id => [$this->question->id => $v]]];
    Mark::create(['student_id' => $this->student->id, 'question_id' => $this->question->id, 'marks' => 4]);

    modPost($this, $host, 'moderation.moderate', $this->delegation, $this->section)->assertSessionHas('error');
    modPost($this, $examiner, 'moderation.submit', $this->delegation, $this->section);
    modPost($this, $examiner, 'moderation.moderate', $this->delegation, $this->section)->assertForbidden();
    modPost($this, $host, 'moderation.moderate', $this->delegation, $this->section)->assertSessionHas('error');
    modPost($this, $host, 'moderation.approve', $this->delegation, $this->section);
    modPost($this, $host, 'moderation.moderate', $this->delegation, $this->section)->assertSessionHas('success');

    foreach ([$examiner, $host] as $user) {
        modPost($this, $user, 'moderation.saveMarks', $this->delegation, $this->section, $data('8'))->assertForbidden();
    }
    modPost($this, $examiner, 'moderation.submit', $this->delegation, $this->section)->assertSessionHas('error');
    expect((float) Mark::first()->marks)->toBe(4.0);

    modPost($this, $examiner, 'moderation.unlock', $this->delegation, $this->section, ['reason' => 'please'])->assertForbidden();
    modPost($this, $host, 'moderation.unlock', $this->delegation, $this->section, [])->assertSessionHasErrors('reason');
    expect(MarkModeration::stateOf($this->delegation->id, $this->section->id))->toBe('moderated');

    modPost($this, $host, 'moderation.unlock', $this->delegation, $this->section, ['reason' => 'typo in Q1'])->assertSessionHas('success');
    modPost($this, $examiner, 'moderation.saveMarks', $this->delegation, $this->section, $data('6'))->assertSessionHas('success');
    expect((float) Mark::first()->marks)->toBe(6.0);

    $events = AuditEvent::where('action', 'moderation.state')->orderBy('id')->get();
    expect($events->map(fn ($e) => $e->after['state'])->all())->toBe(['submitted', 'moderated', 'open'])
        ->and($events->last()->reason)->toBe('typo in Q1')->and($events->last()->actor_id)->toBe($host->id)
        ->and($events->last()->delegation_id)->toBe($this->delegation->id);
});

test('a lock is per delegation and section', function () {
    ['examiner' => $examiner] = modUsers($this->delegation);
    $other = Section::factory()->create();
    $q = QuestionFactory::new()->create(['section_id' => $other->id]);
    modPost($this, $examiner, 'moderation.submit', $this->delegation, $this->section);

    modPost($this, $examiner, 'moderation.saveMarks', $this->delegation, $other, ['students' => [$this->student->id], 'marks' => [$this->student->id => [$q->id => '1']]])
        ->assertSessionHas('success');
});

test('an examiner cannot submit or read the lock state of another delegation', function () {
    $rival = Delegation::factory()->create(['name' => 'Rival']);
    $rivalExaminer = User::factory()->create(['role_id' => 4, 'team' => 'Rival']);

    modPost($this, $rivalExaminer, 'moderation.submit', $this->delegation, $this->section)->assertForbidden();
    expect(MarkModeration::count())->toBe(0);
});

test('the moderation page shows the state and hides the form once locked', function () {
    ['examiner' => $examiner, 'host' => $host] = modUsers($this->delegation);
    $show = route('moderation.show', [$this->delegation->id, $this->section->id]);

    $this->actingAs($examiner)->get($show)->assertSee('Status: Open')->assertSee('Submit for moderation')->assertSee('Save Marks');
    modPost($this, $examiner, 'moderation.submit', $this->delegation, $this->section);
    $this->actingAs($examiner)->get($show)->assertSee('Status: Submitted')->assertDontSee('Save Marks')->assertDontSee('Submit for moderation');
    $this->actingAs($host)->get($show)->assertSee('Unlock')->assertSee('Save Marks');
    $this->actingAs($host)->get($show)->assertSee('Awaiting review')->assertDontSee('Finalise and lock')->assertSee('Approve marks');
    modPost($this, $host, 'moderation.approve', $this->delegation, $this->section);
    $this->actingAs($host)->get($show)->assertSee('Finalise and lock');
    modPost($this, $host, 'moderation.moderate', $this->delegation, $this->section);
    $this->actingAs($host)->get($show)->assertSee('Status: Moderated')->assertDontSee('Save Marks')->assertSee('Moderation history');
});

test('marks cannot be submitted while a question in the section has no max mark', function () {
    ['examiner' => $examiner] = modUsers($this->delegation);
    QuestionFactory::new()->create(['section_id' => $this->section->id, 'max_marks' => null]);

    modPost($this, $examiner, 'moderation.submit', $this->delegation, $this->section)
        ->assertSessionHas('error', __('moderation.submit_needs_max'));
    expect(MarkModeration::stateOf($this->delegation->id, $this->section->id))->not->toBe('submitted');
});
