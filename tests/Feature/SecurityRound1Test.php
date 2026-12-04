<?php

use App\Http\Middleware\VerifyCsrfToken;
use App\Livewire\CreateTranslationForm;
use App\Livewire\TranslationCompare;
use App\Livewire\UpdatePoll;
use App\Models\Delegation;
use App\Models\Poll;
use App\Models\Question;
use App\Models\QuestionTranslation;
use App\Models\Section;
use App\Models\Student;
use App\Models\Submission;
use App\Models\Translation;
use App\Models\User;
use App\Support\CanonicalId;
use App\Support\RichText;
use App\Support\UploadedImageSrcSanitizer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    $this->withoutMiddleware(VerifyCsrfToken::class);
    config(['olym.demo.leader_authoring' => true]);
    $this->a = Delegation::factory()->create(['name' => 'AAA']);
    $this->b = Delegation::factory()->create(['name' => 'BBB']);
    $this->leaderA = User::factory()->withoutRole()->create();
    $this->leaderA->grantRole('leader', $this->a);
    $this->official = Section::create(['title' => 'Official', 'description' => 'x']);
    $this->q = Question::create(['section_id' => $this->official->id, 'title' => 'Q1', 'content' => '<p>orig</p>', 'max_marks' => 10]);
    $this->privB = Section::create(['title' => 'B private', 'description' => 'x', 'owner_delegation_id' => $this->b->id]);
    $this->qB = Question::create(['section_id' => $this->privB->id, 'title' => 'QB', 'content' => '<p>B secret</p>', 'max_marks' => 10]);
    $this->tA = Translation::create(['delegation_id' => $this->a->id, 'language' => 'French']);
});

test('canonical ids are exactly the positive integers without sign, dot, exponent, space or leading zero', function () {
    expect(CanonicalId::parse('5'))->toBe(5)->and(CanonicalId::parse(5))->toBe(5);
    foreach (['5.0', '+5', '5e0', ' 5', '05', '0', '-1', '', '5 ', '0x5', 5.0, null, [], '99999999999999999999'] as $bad) {
        expect(CanonicalId::parse($bad))->toBeNull();
    }
});

dataset('non-canonical', fn () => ['%d.0', '+%d', '%de0', '%%20%d', '0%d']);

test('a non-canonical id never reaches a section, question or translation route', function (string $pattern) {
    $id = fn ($n) => sprintf($pattern, $n);
    $before = [Section::count(), $this->q->fresh()->content, Question::count()];
    $u = $this->actingAs($this->leaderA);

    foreach ([
        ['DELETE', '/sections/'.$id($this->official->id)],
        ['POST', '/questions/'.$id($this->q->id).'/save-content', ['content' => '<p>pwn</p>']],
        ['POST', '/questions/generate-pdf/'.$id($this->q->id)],
        ['GET', '/downloads/untranslated/sections/'.$id($this->privB->id)],
        ['GET', "/moderation/{$this->a->id}/".$id($this->privB->id)],
        ['GET', "/translations/{$this->tA->id}/sections/".$id($this->privB->id).'/questions'],
        ['POST', "/moderation/{$this->a->id}/".$id($this->privB->id).'/save', ['students' => [], 'marks' => []]],
    ] as $r) {
        expect($u->call($r[0], $r[1], $r[2] ?? [])->status())->toBeIn([403, 404], "{$r[0]} {$r[1]}");
    }
    foreach (['1.0', '+1', '1e0'] as $sid) {
        $status = $u->post('/questions', ['title' => 't', 'description' => 'd', 'section_id' => str_replace('1', (string) $this->official->id, $sid), 'max_marks' => 5])->status();
        expect($status)->toBeIn([403, 404], "section_id $sid");
    }
    expect([Section::count(), $this->q->fresh()->content, Question::count()])->toBe($before);
})->with('non-canonical');

test('question store re-checks authoring: a leader cannot add to an official section', function () {
    $this->actingAs($this->leaderA)->post('/questions', ['title' => 't', 'description' => 'd', 'section_id' => $this->official->id, 'max_marks' => 5])->assertForbidden();
    expect(Question::where('section_id', $this->official->id)->count())->toBe(1);
});

test('a grader cannot upload a sheet into another delegation\'s private section', function () {
    Storage::fake(config('submissions.disk'));
    $grader = User::factory()->withoutRole()->create();
    $grader->grantRole('grader', $this->a);
    $student = Student::create(['delegation_id' => $this->a->id, 'name' => 'Alice', 'serialNo' => 'A-1', 'country' => 'AAA']);
    $pdf = UploadedFile::fake()->createWithContent('a.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
    $this->actingAs($grader)->post('/submissions/store', ['student_id' => $student->id, 'section_id' => $this->privB->id, 'file' => $pdf])->assertForbidden();
    expect(Submission::count())->toBe(0);
});

test('global read-only and participant do not see a delegation\'s marks or sheets; members and global graders do', function () {
    Storage::fake('submissions');
    Storage::disk('submissions')->put('b.pdf', '%PDF-1.4 B');
    $sB = Student::create(['delegation_id' => $this->b->id, 'name' => 'B-001', 'serialNo' => 'B-001', 'country' => 'BBB']);
    $sub = Submission::create(['student_id' => $sB->id, 'section_id' => $this->official->id, 'file' => 'b.pdf', 'disk' => 'submissions', 'pages' => 1]);
    foreach (['read-only', 'participant'] as $bundle) {
        $u = User::factory()->withoutRole()->create();
        $u->grantRole($bundle);
        $this->actingAs($u)->get("/moderation/{$this->b->id}/{$this->official->id}")->assertForbidden();
        $this->actingAs($u)->get("/submissions/{$sub->id}/download")->assertForbidden();
        $this->actingAs($u)->get("/submissions/{$sub->id}/versions")->assertForbidden();
        $this->actingAs($u)->get('/submissions')->assertOk()->assertDontSee('B-001');
    }
    $roB = User::factory()->withoutRole()->create();
    $roB->grantRole('read-only', $this->b);
    $this->actingAs($roB)->get("/moderation/{$this->b->id}/{$this->official->id}")->assertOk();
    $this->actingAs($roB)->get("/submissions/{$sub->id}/download")->assertOk();
    $globalGrader = User::factory()->withoutRole()->create();
    $globalGrader->grantRole('grader');
    $this->actingAs($globalGrader)->get("/moderation/{$this->b->id}/{$this->official->id}")->assertOk();
});

test('rich text keeps only editor classes and drops scheme-relative links', function () {
    $out = RichText::clean('<div class="fixed inset-0 z-50 bg-white"><a href="//evil.com/x">Login</a></div><a href="/\\evil.com">x</a><span class="text-huge marker-yellow">ok</span><a href="/sections/1">in</a>');
    expect($out)->not->toContain('fixed')->not->toContain('z-50')->not->toContain('evil.com')
        ->toContain('class="text-huge marker-yellow"')->toContain('href="/sections/1"');
});

test('uploaded image hosts come from APP_URL only, never the Host header', function () {
    config(['app.url' => 'https://olym.example']);
    // runningInConsole() hid the old request-host branch in tests, so this pins the APP_URL-only rule.
    expect(UploadedImageSrcSanitizer::isAllowed('http://attacker.test/storage/uploads/x.png'))->toBeFalse()
        ->and(UploadedImageSrcSanitizer::isAllowed('https://olym.example/storage/uploads/x.png'))->toBeTrue();
});

test('/pdfs refuses NUL bytes and stale PDFs of deleted questions', function () {
    $this->actingAs($this->leaderA)->get('/pdfs/%00')->assertNotFound();
    $this->actingAs($this->leaderA)->get('/pdfs/questions/x.pdf%00.txt')->assertNotFound();
    $dir = public_path('pdfs/questions');
    @mkdir($dir, 0775, true);
    $file = $dir.'/question_987654.pdf';
    file_put_contents($file, '%PDF-1.4 stale');
    try {
        $this->actingAs($this->leaderA)->get('/pdfs/questions/question_987654.pdf')->assertNotFound();
    } finally {
        @unlink($file);
    }
});

test('the dead createTranslation route is gone', function () {
    expect(app('router')->getRoutes()->getByName('translations.createTranslation'))->toBeNull();
});

test('confirm_overwrite without a conflict does not skip the version check, and a final translation is not written', function () {
    $translator = User::factory()->withoutRole()->create();
    $translator->grantRole('translator', $this->a);
    $qt = QuestionTranslation::create(['question_id' => $this->q->id, 'translation_id' => $this->tA->id, 'content' => '<p>v</p>']);
    $v = (int) $qt->fresh()->save_version;
    // Conflict: stored moved to v+1 after the form opened at v; overwrite replaces exactly that version.
    $this->actingAs($translator)->put("/translation/{$qt->id}", ['content' => '<p>one</p>', 'base_updated_at' => (string) $v]);
    $this->actingAs($translator)->put("/translation/{$qt->id}", ['content' => '<p>two</p>', 'base_updated_at' => (string) $v, 'confirm_overwrite' => '1']);
    expect($qt->fresh()->content)->toBe('<p>two</p>');
    // A stale base far in the future with overwrite: stored != base, so overwrite applies to the stored version only once.
    $this->tA->finalise($this->official->id, $translator);
    $this->actingAs($translator)->put("/translation/{$qt->id}", ['content' => '<p>three</p>', 'base_updated_at' => (string) ($v + 2), 'confirm_overwrite' => '1'])->assertForbidden();
    expect($qt->fresh()->content)->toBe('<p>two</p>');
});

test('saving an expired poll keeps its past deadline', function () {
    $host = User::factory()->withoutRole()->create();
    $host->grantRole('host');
    $poll = Poll::factory()->create(['end_time' => now()->subHour(), 'state' => 'live']);
    $end = $poll->end_time->toDateTimeString();
    Livewire::actingAs($host)->test(UpdatePoll::class, ['poll' => $poll])->call('submitForm');
    expect($poll->fresh()->end_time?->toDateTimeString())->toBe($end);
});

test('translation create form requires a real delegation id', function () {
    $host = User::factory()->withoutRole()->create();
    $host->grantRole('host');
    Livewire::actingAs($host)->test(CreateTranslationForm::class)
        ->set('delegationId', $this->a->id.'.0')->call('submitForm')->assertHasErrors('delegationId');
    expect(Translation::where('delegation_id', $this->a->id)->count())->toBe(1);
});

test('a compare step without the server-side queue does nothing', function () {
    $translator = User::factory()->withoutRole()->create();
    $translator->grantRole('translator', $this->a);
    $qt = QuestionTranslation::create(['question_id' => $this->q->id, 'translation_id' => $this->tA->id, 'content' => '<p>v</p>']);
    $c = Livewire::actingAs($translator)->test(TranslationCompare::class, ['questionTranslationId' => $qt->id]);
    // A forged queue in the snapshot (the test harness writes the locked property directly) is ignored.
    $c->instance()->queue = ['groq|x'];
    $c->call('step');
    expect($c->get('queue'))->toBe([]);
});

test('the dashboard shows translation status only for the delegations a single-delegation admin manages', function () {
    Translation::create(['delegation_id' => $this->b->id, 'language' => 'Klingon']);
    $admin = User::factory()->withoutRole()->create();
    $admin->grantRole('admin', $this->a);
    $this->actingAs($admin)->get('/dashboard')->assertOk()->assertDontSee('Klingon');
});

test('X-Forwarded-For counts only from a configured trusted proxy', function () {
    Route::get('/_ip_probe', fn () => request()->ip())->middleware('web');
    $server = ['REMOTE_ADDR' => '172.18.0.1', 'HTTP_X_FORWARDED_FOR' => '203.0.113.7'];

    config(['app.trusted_proxies' => '']);
    expect($this->call('GET', '/_ip_probe', [], [], [], $server)->getContent())->toBe('172.18.0.1');

    config(['app.trusted_proxies' => '172.16.0.0/12']);
    expect($this->call('GET', '/_ip_probe', [], [], [], $server)->getContent())->toBe('203.0.113.7');
});

it('answers 404, not 500, for an id longer than any row id', function () {
    $host = User::factory()->withoutRole()->create();
    $host->grantRole('host');

    $this->actingAs($host)->get('/moderation/1/1/readings/99999999999999999999')->assertNotFound();
    $this->actingAs($host)->put('/glossary/site/99999999999999999999', ['term' => 'x'])->assertNotFound();
});
