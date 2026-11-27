<?php

use App\Models\Comment;
use App\Models\Delegation;
use App\Models\Section;
use App\Models\Student;
use App\Models\Submission;
use App\Models\User;
use App\Services\ChatGPTService;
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

test('categorize passes the comment texts to the ChatGPT service and shows the summary', function () {
    $user = User::factory()->create(['role_id' => 2]);
    Comment::create(['content' => 'first remark', 'user_id' => $user->id, 'question_id' => $this->question->id]);
    Comment::create(['content' => 'second remark', 'user_id' => $user->id, 'question_id' => $this->question->id]);

    $this->mock(ChatGPTService::class, function ($mock) {
        $mock->shouldReceive('categorizeComments')->once()
            ->with(['first remark', 'second remark'])
            ->andReturn('Category 1: Wording summary');
    });

    $this->actingAs($user)->get(route('comments.categorize', $this->question->id))
        ->assertOk()->assertSee('Wording summary');
});

test('categorize with no comments redirects with an error and never calls the service', function () {
    $this->mock(ChatGPTService::class, fn ($mock) => $mock->shouldNotReceive('categorizeComments'));

    $this->actingAs(User::factory()->create(['role_id' => 2]))
        ->get('/comments/categorize/' . $this->question->id)
        ->assertRedirect();
});

test('an admin can upload a submission pdf', function () {
    Storage::fake('public');

    $this->actingAs(User::factory()->create(['role_id' => 2]))
        ->post(route('submissions.store'), [
            'student_id' => $this->student->id,
            'section_id' => $this->section->id,
            'file' => UploadedFile::fake()->create('answer.pdf', 100, 'application/pdf'),
        ])->assertRedirect(route('submissions.index'))->assertSessionHas('success');

    $submission = Submission::first();
    expect($submission->student_id)->toBe($this->student->id);
    Storage::disk('public')->assertExists($submission->file);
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
            'file' => UploadedFile::fake()->create('answer.pdf', 100, 'application/pdf'),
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
