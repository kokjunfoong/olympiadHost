<?php

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Delegation;
use App\Models\Mark;
use App\Models\Poll;
use App\Models\Question;
use App\Models\QuestionLog;
use App\Models\Section;
use App\Models\Student;
use App\Models\User;
use Database\Factories\QuestionFactory;

beforeEach(function () {
    $this->withoutMiddleware(VerifyCsrfToken::class);
    $this->host = User::factory()->create(['role_id' => 1]);
});

test('creating a question records its description and a title edit is logged as a diff', function () {
    $section = Section::factory()->create();
    $this->actingAs($this->host)->post(route('questions.store'), ['title' => 'Old T', 'description' => 'Desc body', 'max_marks' => 5, 'section_id' => $section->id])->assertRedirect();
    $q = Question::where('title', 'Old T')->firstOrFail();
    expect(QuestionLog::where('question_id', $q->id)->where('operation', 'creation')->value('updated_content'))->toBe('Desc body');

    $this->actingAs($this->host)->put(route('questions.updateTitle', $q), ['title' => 'New T', 'max_marks' => 5])->assertRedirect();
    $this->actingAs($this->host)->put(route('questions.updateTitle', $q), ['title' => 'New T', 'max_marks' => 5])->assertRedirect();
    $logs = QuestionLog::where('question_id', $q->id)->where('operation', 'title_update')->get();
    expect($logs)->toHaveCount(1)->and($logs[0]->original_content)->toBe('Old T')->and($logs[0]->updated_content)->toBe('New T');

    // An old creation row with no content still renders.
    QuestionLog::create(['user_id' => $this->host->id, 'question_id' => $q->id, 'operation' => 'create', 'original_content' => null, 'updated_content' => null]);
    $this->actingAs($this->host)->get(route('questions.logs', $q))->assertOk()
        ->assertSee('Old T')->assertSee('New T')->assertSee('Desc body')->assertSee(__('questions.op_title_update'))
        ->assertSee(__('questions.no_content_recorded_for_this'));
});

test('marks are checked against the question max and the typed value survives a failed save', function ($mark, bool $ok) {
    $d = Delegation::factory()->create();
    $section = Section::factory()->create();
    $q = QuestionFactory::new()->create(['section_id' => $section->id, 'max_marks' => 10]);
    $s = Student::factory()->create(['delegation_id' => $d->id]);
    $res = $this->actingAs($this->host)->from(route('moderation.show', [$d->id, $section->id]))
        ->post(route('moderation.saveMarks', [$d->id, $section->id]), ['students' => [$s->id], 'marks' => [$s->id => [$q->id => $mark]]]);
    if ($ok) {
        $res->assertSessionHas('success');
        expect((float) Mark::where('student_id', $s->id)->value('marks'))->toBe((float) $mark);
    } else {
        $res->assertSessionHasErrors();
        expect(Mark::where('student_id', $s->id)->exists())->toBeFalse();
    }
})->with([
    'at max' => ['10', true],
    'over max' => ['10.5', false],
    'way over' => ['99', false],
    'negative' => ['-1', false],
    'text' => ['abc', false],
]);

test('saving with no student selected keeps the typed marks and shows the max attribute', function () {
    $d = Delegation::factory()->create();
    $section = Section::factory()->create();
    $q = QuestionFactory::new()->create(['section_id' => $section->id, 'max_marks' => 10]);
    $s = Student::factory()->create(['delegation_id' => $d->id]);
    $show = route('moderation.show', [$d->id, $section->id]);
    $this->actingAs($this->host)->post(route('moderation.saveMarks', [$d->id, $section->id]), ['marks' => [$s->id => [$q->id => '6.5']]])
        ->assertRedirect($show)->assertSessionHas('error');
    $this->actingAs($this->host)->get($show)->assertOk()->assertSee('value="6.5"', false)->assertSee('max="10"', false)
        ->assertSee(__('moderation.no_students_selected'));
});

test('draft polls are hidden from non-hosts and labelled for hosts; far deadlines read as none', function () {
    $draft = Poll::factory()->create(['state' => 'draft', 'title' => 'DRAFTPOLL', 'end_time' => now()->addDay()]);
    $live = Poll::factory()->create(['state' => 'live', 'title' => 'LIVEPOLL', 'end_time' => '9999-12-31 00:00:00']);
    $member = User::factory()->create(['role_id' => 4]);

    $this->actingAs($member)->get(route('voting.index'))->assertOk()->assertDontSee('DRAFTPOLL')->assertSee('LIVEPOLL')->assertSee(__('voting.no_deadline'));
    $this->actingAs($member)->get(route('voting.show', $draft))->assertNotFound();

    $this->actingAs($this->host)->get(route('voting.index'))->assertSee('DRAFTPOLL');
    $this->actingAs($this->host)->get(route('voting.show', $draft))->assertOk()
        ->assertSee(__('voting.draft_not_open'))->assertDontSee(__('voting.voting_closed'))->assertDontSee(__('voting.not_voted_yet'));
    $this->actingAs($this->host)->get(route('voting.show', $live))->assertOk();
});

test('the sections list offers creating a section to those who may and the welcome page uses the app name', function () {
    $this->actingAs($this->host)->get(route('sections.index'))->assertOk()->assertSee('data-create-section', false);
    $this->actingAs(User::factory()->create(['role_id' => 4]))->get(route('sections.index'))->assertDontSee('data-create-section', false);
    auth()->logout();
    $this->get('/')->assertSee('<title>'.e(config('app.name')).'</title>', false);
});
