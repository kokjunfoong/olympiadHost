<?php

use App\Ai\CommentGrouping\GroupingParser;
use App\Ai\Contracts\AiClient;
use App\Ai\Testing\FakeAiClient;
use App\Models\AuditEvent;
use App\Models\Comment;
use App\Models\CommentGrouping;
use App\Models\Delegation;
use App\Models\Section;
use App\Models\Student;
use App\Models\Submission;
use App\Models\User;
use App\Support\Simulation\SheetFiles;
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

function groupingReply(array $groups, ?string $suggestion = 'Add units.'): string
{
    return json_encode(['groups' => $groups, 'suggestion' => $suggestion]);
}

test('categorize passes the comment ids and texts to the AI client and stores the grouping', function () {
    $user = User::factory()->create(['role_id' => 2]);
    $c1 = Comment::create(['content' => 'first remark', 'user_id' => $user->id, 'question_id' => $this->question->id]);
    $c2 = Comment::create(['content' => 'second remark', 'user_id' => $user->id, 'question_id' => $this->question->id]);

    $fake = new FakeAiClient(['comment_grouping' => groupingReply([['title' => 'Wording', 'summary' => 'Wording summary', 'comment_ids' => [$c1->id, $c2->id]]])]);
    $this->app->instance(AiClient::class, $fake);

    $this->actingAs($user)->post(route('comments.categorize', $this->question->id))
        ->assertRedirect(route('comment.show', $this->question->id));

    expect($fake->calls)->toHaveCount(1);
    expect($fake->calls[0]['prompt'])->toContain("- [{$c1->id}] first remark")->toContain("- [{$c2->id}] second remark");

    $stored = CommentGrouping::sole();
    expect($stored->question_id)->toBe($this->question->id)->and($stored->created_by)->toBe($user->id)
        ->and($stored->provider)->toBe('fake')->and($stored->model)->toBe('fake-model')->and($stored->comment_count)->toBe(2)
        ->and($stored->groups[0]['comment_ids'])->toBe([$c1->id, $c2->id])->and($stored->suggestion)->toBe('Add units.');
    $audit = AuditEvent::where('action', 'ai.comment_grouping')->sole();
    expect($audit->subject_id)->toBe((string) $this->question->id)->and($audit->after['comments'])->toBe(2);
});

test('a stored grouping is shown on reload with who, when and model', function () {
    $user = User::factory()->create(['role_id' => 2, 'name' => 'Host Hana']);
    $c1 = Comment::create(['content' => 'first remark', 'user_id' => $user->id, 'question_id' => $this->question->id]);
    $this->app->instance(AiClient::class, new FakeAiClient(['comment_grouping' => groupingReply([['title' => 'Wording', 'summary' => 'Wording summary', 'comment_ids' => [$c1->id]]])]));

    $this->actingAs($user)->post(route('comments.categorize', $this->question->id))->assertRedirect();

    $this->actingAs($user)->get(route('comment.show', $this->question->id))->assertOk()
        ->assertSee('Wording summary')->assertSee('Host Hana')->assertSee('fake / fake-model')->assertSee('Run again')
        ->assertDontSee('data-grouping-stale', false)->assertDontSee('data-grouping-history', false);
});

test('a note appears when comments were added after the grouping, and older runs are listed and viewable', function () {
    $user = User::factory()->create(['role_id' => 2]);
    $c1 = Comment::create(['content' => 'first remark', 'user_id' => $user->id, 'question_id' => $this->question->id]);
    $fake = new FakeAiClient(['comment_grouping' => groupingReply([['title' => 'Old theme', 'summary' => 'Old run', 'comment_ids' => [$c1->id]]])]);
    $this->app->instance(AiClient::class, $fake);
    $this->actingAs($user)->post(route('comments.categorize', $this->question->id));
    $first = CommentGrouping::sole();

    Comment::create(['content' => 'late remark', 'user_id' => $user->id, 'question_id' => $this->question->id]);
    $this->actingAs($user)->get(route('comment.show', $this->question->id))->assertSee('data-grouping-stale', false);

    $fake->replies['comment_grouping'] = groupingReply([['title' => 'New theme', 'summary' => 'New run', 'comment_ids' => []]]);
    $this->actingAs($user)->post(route('comments.categorize', $this->question->id));
    expect(CommentGrouping::count())->toBe(2);

    $page = $this->actingAs($user)->get(route('comment.show', $this->question->id))->assertSee('New run')->assertDontSee('data-grouping-stale', false)->assertSee('data-grouping-history', false);
    $page->assertDontSee('Old run');
    $this->actingAs($user)->get(route('comment.show', ['question' => $this->question->id, 'run' => $first->id]))
        ->assertSee('Old run')->assertSee('data-grouping-stale', false);
});

test('hostile AI output is cleaned: foreign comment ids dropped, markup stripped, lengths clamped, output escaped', function () {
    $user = User::factory()->create(['role_id' => 2]);
    $mine = Comment::create(['content' => 'my remark', 'user_id' => $user->id, 'question_id' => $this->question->id]);
    $otherQuestion = QuestionFactory::new()->create(['section_id' => $this->section->id]);
    $foreign = Comment::create(['content' => 'SECRET other question', 'user_id' => $user->id, 'question_id' => $otherQuestion->id]);

    $this->app->instance(AiClient::class, new FakeAiClient(['comment_grouping' => groupingReply([
        ['title' => '<script>alert(1)</script>Theme <b>one</b>', 'summary' => str_repeat('x', 5000), 'comment_ids' => [$mine->id, $foreign->id, 424242, 'abc', [1]]],
        ['title' => '   ', 'summary' => 'untitled', 'comment_ids' => [$mine->id]],
        'not a group',
    ], '<img src=x onerror=alert(2)>Do it')]));

    $this->actingAs($user)->post(route('comments.categorize', $this->question->id))->assertRedirect();

    $stored = CommentGrouping::sole();
    expect($stored->groups)->toHaveCount(1)
        ->and($stored->groups[0]['comment_ids'])->toBe([$mine->id])
        ->and($stored->groups[0]['title'])->not->toContain('<')
        ->and(mb_strlen($stored->groups[0]['summary']))->toBe(GroupingParser::MAX_SUMMARY)
        ->and($stored->suggestion)->toBe('Do it');
    $this->actingAs($user)->get(route('comment.show', $this->question->id))->assertDontSee('<script>alert', false)->assertDontSee('SECRET other question')->assertDontSee('onerror');
});

test('markup in a title that survives parsing is still escaped on the page', function () {
    $user = User::factory()->create(['role_id' => 2]);
    Comment::create(['content' => 'remark', 'user_id' => $user->id, 'question_id' => $this->question->id]);
    CommentGrouping::create(['question_id' => $this->question->id, 'created_by' => $user->id, 'provider' => 'p', 'model' => 'm', 'comment_count' => 1,
        'groups' => [['title' => '<i>raw</i>', 'summary' => '<u>s</u>', 'comment_ids' => []]]]);

    $this->actingAs($user)->get(route('comment.show', $this->question->id))->assertSee('&lt;i&gt;raw&lt;/i&gt;', false)->assertDontSee('<i>raw</i>', false);
});

test('a reply that is not JSON is kept as one plain summary group, and an empty reply stores nothing', function () {
    $user = User::factory()->create(['role_id' => 2]);
    Comment::create(['content' => 'remark', 'user_id' => $user->id, 'question_id' => $this->question->id]);
    $fake = new FakeAiClient(['comment_grouping' => 'Category 1: <b>plain</b> text']);
    $this->app->instance(AiClient::class, $fake);

    $this->actingAs($user)->post(route('comments.categorize', $this->question->id))->assertRedirect();
    expect(CommentGrouping::sole()->groups[0]['summary'])->toBe('Category 1: plain text');

    $fake->replies['comment_grouping'] = '   ';
    $this->actingAs($user)->post(route('comments.categorize', $this->question->id))->assertSessionHas('error');
    expect(CommentGrouping::count())->toBe(1);
});

test('a failed grouping call shows the service failure text and never the provider message', function () {
    $user = User::factory()->create(['role_id' => 2]);
    Comment::create(['content' => 'remark', 'user_id' => $user->id, 'question_id' => $this->question->id]);
    $this->app->instance(AiClient::class, new FakeAiClient(['comment_grouping' => new RuntimeException('upstream exploded sk-FAKEKEY')]));

    $this->actingAs($user)->post(route('comments.categorize', $this->question->id))
        ->assertSessionHas('error', __('ai.failure_service'));
    expect(session('error'))->not->toContain('sk-FAKEKEY');
});

test('a user without manage-polls cannot run or see the grouping', function () {
    $host = User::factory()->create(['role_id' => 2]);
    $leader = User::factory()->create(['role_id' => 4]);
    $c = Comment::create(['content' => 'remark', 'user_id' => $host->id, 'question_id' => $this->question->id]);
    CommentGrouping::create(['question_id' => $this->question->id, 'created_by' => $host->id, 'provider' => 'p', 'model' => 'm', 'comment_count' => 1,
        'groups' => [['title' => 'Hidden theme', 'summary' => 'Hidden summary', 'comment_ids' => [$c->id]]]]);
    $fake = new FakeAiClient(['comment_grouping' => groupingReply([])]);
    $this->app->instance(AiClient::class, $fake);

    $this->actingAs($leader)->post(route('comments.categorize', $this->question->id))->assertForbidden();
    expect($fake->calls)->toBe([])->and(CommentGrouping::count())->toBe(1);
    $this->actingAs($leader)->get(route('comment.show', $this->question->id))->assertOk()
        ->assertDontSee('Hidden theme')->assertDontSee('data-comment-grouping', false);
    $this->actingAs($leader)->get(route('comment.show', ['question' => $this->question->id, 'run' => 1]))->assertDontSee('Hidden summary');
});

test('categorize with no comments redirects with an error and never calls the service', function () {
    $fake = new FakeAiClient(['comment_grouping' => 'x']);
    $this->app->instance(AiClient::class, $fake);

    $this->actingAs(User::factory()->create(['role_id' => 2]))
        ->post('/comments/categorize/'.$this->question->id)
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

    $grader = User::factory()->withoutRole()->create();
    $grader->grantRole('grader', $this->student->delegation_id);
    $response = $this->actingAs($grader)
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
