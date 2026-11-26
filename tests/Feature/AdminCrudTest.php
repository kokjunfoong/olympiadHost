<?php

use App\Models\Question;
use App\Models\QuestionLog;
use App\Models\Section;
use App\Models\User;
use Database\Factories\QuestionFactory;

test('an admin can create a section', function () {
    $this->actingAs(User::factory()->create(['role_id' => 2]))
        ->post(route('sections.store'), ['title' => 'Algebra', 'description' => 'Equations'])
        ->assertRedirect(route('dashboard'))
        ->assertSessionHas('success');

    expect(Section::where('title', 'Algebra')->exists())->toBeTrue();
});

test('section creation validates its input', function () {
    $this->actingAs(User::factory()->create(['role_id' => 2]))
        ->post(route('sections.store'), ['title' => '', 'description' => ''])
        ->assertSessionHasErrors(['title', 'description']);

    expect(Section::count())->toBe(0);
});

test('an admin can create a question in a section and a log entry is written', function () {
    $admin = User::factory()->create(['role_id' => 2]);
    $section = Section::factory()->create();

    $this->actingAs($admin)
        ->post(route('questions.store'), [
            'title' => 'Q1',
            'description' => 'First',
            'section_id' => $section->id,
        ])
        ->assertRedirect(route('sections.show', $section));

    $question = Question::where('title', 'Q1')->first();
    expect($question->section_id)->toBe($section->id);
    expect(QuestionLog::where('question_id', $question->id)->where('operation', 'creation')->exists())->toBeTrue();
});

test('a question needs an existing section', function () {
    $this->actingAs(User::factory()->create(['role_id' => 2]))
        ->post(route('questions.store'), ['title' => 'Q', 'description' => 'd', 'section_id' => 999])
        ->assertSessionHasErrors('section_id');
});

test('an admin can delete a section', function () {
    $section = Section::factory()->create();

    $this->actingAs(User::factory()->create(['role_id' => 2]))
        ->delete(route('sections.delete', $section))
        ->assertRedirect();

    expect(Section::find($section->id))->toBeNull();
});

test('an examiner is redirected to unauthorized on every admin write', function () {
    $examiner = User::factory()->create(['role_id' => 4]);
    $section = Section::factory()->create();
    $question = QuestionFactory::new()->create(['section_id' => $section->id]);

    $this->actingAs($examiner)->post(route('sections.store'), ['title' => 'X', 'description' => 'Y'])
        ->assertRedirect(route('unauthorized'));
    $this->actingAs($examiner)->post(route('questions.store'), ['title' => 'X', 'description' => 'Y', 'section_id' => $section->id])
        ->assertRedirect(route('unauthorized'));
    $this->actingAs($examiner)->delete(route('sections.delete', $section))
        ->assertRedirect(route('unauthorized'));
    $this->actingAs($examiner)->delete(route('questions.destroy', $question))
        ->assertRedirect(route('unauthorized'));

    expect(Section::count())->toBe(1);
    expect(Question::count())->toBe(1);
});

test('a leader is also kept out of admin pages', function () {
    $this->actingAs(User::factory()->create(['role_id' => 3]))
        ->get(route('create'))->assertRedirect(route('unauthorized'));
});
