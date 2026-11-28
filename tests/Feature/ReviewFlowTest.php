<?php

use App\Models\AuditEvent;
use App\Models\Delegation;
use App\Models\Mark;
use App\Models\MarkModeration;
use App\Models\Section;
use App\Models\Student;
use App\Models\User;
use App\Support\Permissions;
use Database\Factories\QuestionFactory;

beforeEach(function () {
    Permissions::install();
    $this->delegation = Delegation::factory()->create();
    $this->other = Delegation::factory()->create();
    $this->section = Section::factory()->create();
    $this->question = QuestionFactory::new()->create(['section_id' => $this->section->id]);
    $this->student = Student::factory()->create(['delegation_id' => $this->delegation->id]);
    Mark::create(['student_id' => $this->student->id, 'question_id' => $this->question->id, 'marks' => 3]);
    $this->host = User::factory()->create(['role_id' => 1]);
    $this->grader = User::factory()->withoutRole()->create();
    $this->grader->grantRole('grader', $this->delegation);
    $this->reviewer = User::factory()->withoutRole()->create();
    $this->reviewer->grantRole('reviewer', $this->delegation);
    $this->rival = User::factory()->withoutRole()->create();
    $this->rival->grantRole('reviewer', $this->other);
    $this->post = fn (User $u, string $route, array $data = []) => $this->actingAs($u)->post(route($route, [$this->delegation->id, $this->section->id]), $data);
    $this->state = fn () => MarkModeration::stateOf($this->delegation->id, $this->section->id);
});

test('a reviewer sends marks back with a reason, the grader resubmits, approval lets the host moderate', function () {
    ($this->post)($this->grader, 'moderation.submit');

    ($this->post)($this->reviewer, 'moderation.sendBack')->assertSessionHasErrors('reason');
    expect(($this->state)())->toBe('submitted');
    ($this->post)($this->reviewer, 'moderation.sendBack', ['reason' => 'Q1 too low'])->assertSessionHas('success');
    expect(($this->state)())->toBe('open');
    $this->actingAs($this->grader)->get(route('moderation.show', [$this->delegation->id, $this->section->id]))->assertSee('Sent back by the reviewer: Q1 too low')->assertSee('Save Marks');

    ($this->post)($this->grader, 'moderation.submit');
    ($this->post)($this->host, 'moderation.moderate')->assertSessionHas('error');
    expect(($this->state)())->toBe('submitted');
    ($this->post)($this->reviewer, 'moderation.approve')->assertSessionHas('success');
    ($this->post)($this->host, 'moderation.moderate')->assertSessionHas('success');
    expect(($this->state)())->toBe('moderated');
    expect(AuditEvent::where('action', 'moderation.review')->orderBy('id')->get()->map(fn ($e) => $e->after['review'])->all())->toBe(['sent_back', 'approved'])
        ->and(AuditEvent::where('action', 'moderation.review')->first()->reason)->toBe('Q1 too low');
});

test('a reviewer reads but cannot grade, submit or moderate, and only reviews its own delegation', function () {
    ($this->post)($this->grader, 'moderation.submit');
    $show = route('moderation.show', [$this->delegation->id, $this->section->id]);
    $this->actingAs($this->reviewer)->get($show)->assertOk()->assertDontSee('Save Marks');

    ($this->post)($this->reviewer, 'moderation.saveMarks', ['students' => [$this->student->id], 'marks' => [$this->student->id => [$this->question->id => 9]]])->assertForbidden();
    ($this->post)($this->reviewer, 'moderation.submit')->assertForbidden();
    ($this->post)($this->reviewer, 'moderation.moderate')->assertForbidden();
    ($this->post)($this->grader, 'moderation.approve')->assertForbidden();
    ($this->post)($this->rival, 'moderation.approve')->assertForbidden();
    $this->actingAs($this->rival)->get($show)->assertForbidden();
    expect((float) Mark::first()->marks)->toBe(3.0)->and(($this->state)())->toBe('submitted');
});

test('editing approved marks as the host drops the approval, and the reviewer label is shown on the grants page', function () {
    ($this->post)($this->grader, 'moderation.submit');
    ($this->post)($this->reviewer, 'moderation.approve');
    ($this->post)($this->host, 'moderation.saveMarks', ['students' => [$this->student->id], 'marks' => [$this->student->id => [$this->question->id => 4]]]);
    ($this->post)($this->host, 'moderation.moderate')->assertSessionHas('error');

    $this->actingAs($this->host)->get(route('users.grants', $this->reviewer))->assertSee('Reviewer — organising team, not part of the delegation');
});
