<?php

use App\Models\Delegation;
use App\Models\Mark;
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
