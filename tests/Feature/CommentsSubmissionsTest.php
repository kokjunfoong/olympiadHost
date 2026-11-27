<?php

use App\Models\Comment;
use App\Models\Delegation;
use App\Models\Section;
use App\Models\Student;
use App\Models\Submission;
use App\Models\User;
use App\Support\Simulation\SheetFiles;
use App\Ai\Contracts\AiClient;
use App\Ai\Testing\FakeAiClient;
use Database\Factories\QuestionFactory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->section = Section::factory()->create(['title' => 'Combinatorics']);
    $this->question = QuestionFactory::new()->create(['section_id' => $this->section->id]);
    $this->student = Student::factory()->create(['serialNo' => '4242']);
});

test('a comment can be stored and is attributed to the user', function () {
    $user = User::factory()->create(['role_id' => 4]);

    $this->actingAs($user)->post(route('comments.store', $this->question), ['content' => 'Typo in line 2'])
        ->assertOk()->assertSee('Typo in line 2');

    $comment = Comment::first();
    expect($comment->user_id)->toBe($user->id);
    expect($comment->question_id)->toBe($this->question->id);
});

test('an empty comment is rejected', function () {
    $this->actingAs(User::factory()->create(['role_id' => 4]))
        ->post(route('comments.store', $this->question), ['content' => ''])
        ->assertSessionHasErrors('content');

    expect(Comment::count())->toBe(0);
});

test('categorize passes the comment texts to the AI client and shows the summary', function () {
    $user = User::factory()->create(['role_id' => 2]);
    Comment::create(['content' => 'first remark', 'user_id' => $user->id, 'question_id' => $this->question->id]);
    Comment::create(['content' => 'second remark', 'user_id' => $user->id, 'question_id' => $this->question->id]);

    $fake = new FakeAiClient(['comment_grouping' => 'Category 1: Wording summary']);
    $this->app->instance(AiClient::class, $fake);

    $this->actingAs($user)->post(route('comments.categorize', $this->question->id))
        ->assertOk()->assertSee('Wording summary');

    expect($fake->calls)->toHaveCount(1);
    expect($fake->calls[0]['prompt'])->toContain('- first remark')->toContain('- second remark');
});

test('categorize with no comments redirects with an error and never calls the service', function () {
    $fake = new FakeAiClient(['comment_grouping' => 'x']);
    $this->app->instance(AiClient::class, $fake);

    $this->actingAs(User::factory()->create(['role_id' => 2]))
        ->post('/comments/categorize/' . $this->question->id)
        ->assertRedirect();

    expect($fake->calls)->toBe([]);
});

test('an admin can upload a submission pdf', function () {
    Storage::fake('submissions');

    $this->actingAs(User::factory()->create(['role_id' => 2]))
        ->post(route('submissions.store'), [
            'student_id' => $this->student->id,
            'section_id' => $this->section->id,
            'file' => UploadedFile::fake()->createWithContent('answer.pdf', SheetFiles::pdf()),
        ])->assertRedirect(route('submissions.index'))->assertSessionHas('success');

    $submission = Submission::first();
    expect($submission->student_id)->toBe($this->student->id);
    Storage::disk('submissions')->assertExists($submission->file);
});

test('submission upload rejects non pdf files and missing fields', function () {
    Storage::fake('public');
    $admin = User::factory()->create(['role_id' => 2]);

    $this->actingAs($admin)->post(route('submissions.store'), [
        'student_id' => $this->student->id,
        'section_id' => $this->section->id,
        'file' => UploadedFile::fake()->create('notes.txt', 10, 'text/plain'),
    ])->assertSessionHasErrors('file');

    $this->actingAs($admin)->post(route('submissions.store'), [])
        ->assertSessionHasErrors(['student_id', 'section_id', 'file']);

    expect(Submission::count())->toBe(0);
});

test('an examiner cannot upload a submission', function () {
    Storage::fake('public');

    $this->actingAs(User::factory()->create(['role_id' => 4]))
        ->post(route('submissions.store'), [
            'student_id' => $this->student->id,
            'section_id' => $this->section->id,
            'file' => UploadedFile::fake()->createWithContent('answer.pdf', SheetFiles::pdf()),
        ])->assertForbidden();

    expect(Submission::count())->toBe(0);
});

test('a submission can be downloaded with the serial and section name', function () {
    Storage::fake('public');
    Storage::disk('public')->put('submissions/a.pdf', '%PDF-1.4 test');
    $submission = Submission::create([
        'student_id' => $this->student->id, 'section_id' => $this->section->id, 'file' => 'submissions/a.pdf',
    ]);

    $response = $this->actingAs(User::factory()->create(['role_id' => 4]))
        ->get(route('submissions.download', $submission->id));

    $response->assertOk();
    expect($response->headers->get('content-disposition'))->toContain('4242_Combinatorics.pdf');
});

test('downloading a submission whose file is missing is a 404', function () {
    Storage::fake('public');
    $submission = Submission::create([
        'student_id' => $this->student->id, 'section_id' => $this->section->id, 'file' => 'submissions/gone.pdf',
    ]);

    $this->actingAs(User::factory()->create(['role_id' => 2]))
        ->get(route('submissions.download', $submission->id))->assertNotFound();
});

test('a delegation member cannot download or list another delegation\'s submissions', function () {
    Storage::fake('public');
    Storage::disk('public')->put('submissions/a.pdf', '%PDF-1.4 test');
    $own = Delegation::factory()->create(['name' => 'Mine']);
    $other = Delegation::factory()->create(['name' => 'Theirs']);
    $mine = Student::factory()->create(['delegation_id' => $own->id, 'serialNo' => 'MIN001']);
    $theirs = Student::factory()->create(['delegation_id' => $other->id, 'serialNo' => 'THE001']);
    $ownSubmission = Submission::create(['student_id' => $mine->id, 'section_id' => $this->section->id, 'file' => 'submissions/a.pdf']);
    $foreign = Submission::create(['student_id' => $theirs->id, 'section_id' => $this->section->id, 'file' => 'submissions/a.pdf']);
    $examiner = User::factory()->create(['role_id' => 4, 'team' => 'Mine']);

    $this->actingAs($examiner)->get(route('submissions.download', $ownSubmission->id))->assertOk();
    $this->actingAs($examiner)->get(route('submissions.download', $foreign->id))->assertForbidden();
    $this->actingAs($examiner)->get(route('submissions.index'))->assertSee('MIN001')->assertDontSee('THE001');
});
