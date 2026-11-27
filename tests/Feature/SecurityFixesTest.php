<?php

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Comment;
use App\Models\Delegation;
use App\Models\QuestionTranslation;
use App\Models\Section;
use App\Models\Translation;
use App\Models\User;
use Database\Factories\QuestionFactory;

beforeEach(function () {
    $this->withoutMiddleware(VerifyCsrfToken::class);
    $this->secA = Section::factory()->create();
    $this->secB = Section::factory()->create();
    $this->qA = QuestionFactory::new()->create(['section_id' => $this->secA->id]);
    $this->qB = QuestionFactory::new()->create(['section_id' => $this->secB->id]);
    $this->dA = Delegation::create(['name' => 'A', 'tag' => 'AAA', 'number' => 1]);
    $this->dB = Delegation::create(['name' => 'B', 'tag' => 'BBB', 'number' => 1]);
    $this->tA = Translation::factory()->create(['delegation_id' => $this->dA->id]);
    $this->qtA = QuestionTranslation::factory()->create(['translation_id' => $this->tA->id, 'question_id' => $this->qA->id, 'content' => '<p>SECRET-DRAFT-A</p>']);
    $this->host = User::factory()->withoutRole()->create();
    $this->host->grantRole('host');
});

// C1: a participant's comment must not run script in the host's browser.
test('comment html is sanitised on save and on output', function () {
    $u = User::factory()->withoutRole()->create();
    $u->grantRole('participant', $this->dB);
    $this->actingAs($u)->post(route('comments.store', $this->qA->id), ['content' => '<p><strong>ok</strong><img src=x onerror=alert(1)></p><script>alert(2)</script>'])->assertOk();

    $stored = Comment::latest('id')->first()->content;
    expect($stored)->toContain('<strong>ok</strong>')->not->toContain('onerror')->not->toContain('<script');

    // A row written before the fix is cleaned when shown.
    Comment::create(['content' => '<a href="javascript:alert(3)">x</a><svg onload=alert(4)>', 'question_id' => $this->qA->id, 'user_id' => $u->id]);
    $html = $this->actingAs($this->host)->get(route('comment.show', $this->qA->id))->assertOk()->getContent();
    expect($html)->toContain('<strong>ok</strong>')
        ->not->toContain('onerror=alert(1)')
        ->not->toContain('javascript:alert(3)')
        ->not->toContain('onload=alert(4)');
});

// H2: stored translation HTML must not break out of the editor's <textarea>.
test('translation html cannot break out of the editor textarea and is sanitised on save', function () {
    $this->qtA->update(['content' => '</textarea><script>alert(1)</script>']);
    $html = $this->actingAs($this->host)->get(route('question-translation.editor', $this->qtA->id))->getContent();
    expect($html)->not->toContain('</textarea><script>alert(1)</script>');

    $leader = User::factory()->withoutRole()->create();
    $leader->grantRole('translator', $this->dA);
    $this->actingAs($leader)->put(route('translations.update', $this->qtA->id), ['content' => '<p><em>keep</em></p><img src=x onerror=alert(1)>']);
    expect($this->qtA->fresh()->content)->toContain('<em>keep</em>')->not->toContain('onerror');
});

// H1: a draft translation PDF must not be reachable by another delegation, via /pdfs or the public folder.
test('translation pdfs are stored privately and served only to the delegation', function () {
    \App\Support\TranslationPdf::render($this->qtA);
    $path = $this->qtA->fresh()->file_path;
    expect(file_exists(public_path($path)))->toBeFalse()
        ->and(\Illuminate\Support\Facades\Storage::disk('private_pdfs')->exists($path))->toBeTrue();

    $other = User::factory()->withoutRole()->create();
    $other->grantRole('read-only', $this->dB);
    $this->actingAs($other)->get('/'.$path)->assertNotFound();
    $this->actingAs($other)->get(route('translationPDF.file', $this->qtA->id))->assertForbidden();

    $own = User::factory()->withoutRole()->create();
    $own->grantRole('read-only', $this->dA);
    $r = $this->actingAs($own)->get(route('translationPDF.file', $this->qtA->id))->assertOk();
    expect($r->headers->get('content-type'))->toBe('application/pdf');
});

// M3: a section-A list must not create or delete translations of a question in a finalised section B.
test('the question list refuses a question from another section', function () {
    $u = User::factory()->withoutRole()->create();
    $u->grantRole('translator', $this->dA);
    $this->tA->finalise($this->secB->id, $u);
    $qtB = QuestionTranslation::factory()->create(['translation_id' => $this->tA->id, 'question_id' => $this->qB->id, 'content' => 'final B']);

    \Livewire\Livewire::actingAs($u)->test(\App\Livewire\TranslationQuestionList::class, ['translation' => $this->tA, 'section' => $this->secA])
        ->call('deleteTranslation', $this->qB->id)->assertStatus(404);
    \Livewire\Livewire::actingAs($u)->test(\App\Livewire\TranslationQuestionList::class, ['translation' => $this->tA, 'section' => $this->secA])
        ->call('createTranslation', $this->qB->id)->assertStatus(404);
    expect(QuestionTranslation::find($qtB->id))->not->toBeNull()
        ->and(QuestionTranslation::where('question_id', $this->qB->id)->count())->toBe(1);
});

// M4: a read-only user receives live poll pushes but still cannot run write actions.
test('a read-only user gets the poll push but no write action', function () {
    $ro = User::factory()->readOnly()->create();
    $poll = \App\Models\Poll::factory()->create();
    \Livewire\Livewire::actingAs($ro)->test(\App\Livewire\VotePoll::class, ['poll' => $poll])
        ->dispatch('echo-private:polls,.VoteChanged', [])->assertOk();
    \Livewire\Livewire::actingAs($ro)->test(\App\Livewire\TranslationQuestionList::class, ['translation' => $this->tA, 'section' => $this->secA])
        ->call('deleteTranslation', $this->qA->id)->assertForbidden();
    expect(QuestionTranslation::find($this->qtA->id))->not->toBeNull();
});

// M5: https is forced from APP_URL or FORCE_HTTPS, not from APP_ENV, so http://localhost:8088 loads its assets.
test('https is forced only for an https APP_URL unless FORCE_HTTPS says otherwise', function () {
    $f = [\App\Providers\AppServiceProvider::class, 'shouldForceHttps'];
    expect($f(null, 'http://localhost:8088'))->toBeFalse()
        ->and($f(null, 'https://olymp.example'))->toBeTrue()
        ->and($f('true', 'http://localhost:8088'))->toBeTrue()
        ->and($f('false', 'https://olymp.example'))->toBeFalse()
        ->and($f(false, 'https://olymp.example'))->toBeFalse();
});

// L8: the read-only guard lets through the Livewire update route by name, not any path ending in livewire/update.
test('a read-only user cannot post to a path that merely ends in livewire/update', function () {
    $ro = User::factory()->readOnly()->create();
    \Illuminate\Support\Facades\Route::middleware('web')->post('/evil/livewire/update', fn () => 'wrote')->name('evil');
    $this->actingAs($ro)->post('/evil/livewire/update')->assertForbidden();
});

// M1: the paid AI endpoints are POST only, capped per user per minute and per day, and comment grouping needs the global grant.
test('AI translation is POST only and a burst of requests is capped per minute', function () {
    $fake = new \App\Ai\Testing\FakeAiClient(['translation' => 'neu', 'critique' => 'ok']);
    $this->app->instance(\App\Ai\Contracts\AiClient::class, $fake);
    config(['ai.limits.translation.per_minute' => 3]);
    $u = User::factory()->withoutRole()->create();
    $u->grantRole('translator', $this->dA);

    $this->actingAs($u)->get('/translation/ai/'.$this->qtA->id)->assertStatus(405);
    for ($i = 0; $i < 10; $i++) {
        $this->actingAs($u)->post(route('AItranslation', $this->qtA->id));
    }
    expect(collect($fake->calls)->where('feature', 'translation'))->toHaveCount(3);
    $this->actingAs($u)->post(route('AItranslation', $this->qtA->id))->assertSessionHas('error', fn ($m) => str_contains($m, 'too quickly'));
});

test('AI translation and critique stop at the per-user and global daily cost caps', function () {
    $fake = new \App\Ai\Testing\FakeAiClient(['translation' => 'neu', 'critique' => 'ok']);
    $this->app->instance(\App\Ai\Contracts\AiClient::class, $fake);
    config(['ai.limits.translation.daily_cost_per_user' => 0.10, 'ai.limits.translation.daily_cost_cap' => 1.00, 'ai.limits.critique.daily_cost_per_user' => 0.05]);
    $u = User::factory()->withoutRole()->create();
    $u->grantRole('translator', $this->dA);
    $log = fn (string $feature, ?float $cost, ?int $user, int $in = 0, int $out = 0) => \App\Models\AiUsageLog::create([
        'feature' => $feature, 'provider' => 'openai', 'model' => 'm', 'input_tokens' => $in, 'output_tokens' => $out,
        'duration_ms' => 1, 'cost' => $cost, 'success' => true, 'user_id' => $user,
    ]);

    // Critique cap reached: the translation still comes back, the critique is not called.
    $log('critique', 0.05, $u->id);
    $this->actingAs($u)->post(route('AItranslation', $this->qtA->id))->assertOk()->assertSee('spending limit');
    expect(array_column($fake->calls, 'feature'))->toBe(['translation']);

    $log('translation', 0.10, $u->id);
    $this->actingAs($u)->post(route('AItranslation', $this->qtA->id))->assertSessionHas('error', fn ($m) => str_contains($m, 'spending limit'));

    \App\Models\AiUsageLog::query()->delete();
    $log('translation', 1.00, null);
    $this->actingAs($u)->post(route('AItranslation', $this->qtA->id))->assertSessionHas('error', fn ($m) => str_contains($m, 'for everyone'));
    expect($fake->calls)->toHaveCount(1);
});

test('calls of an unpriced model count toward the caps at the fallback price', function () {
    config(['ai.fallback_price.input' => 2.0, 'ai.fallback_price.output' => 10.0]);
    $u = User::factory()->create();
    \App\Models\AiUsageLog::create(['feature' => 'translation', 'provider' => 'ollama', 'model' => 'local', 'input_tokens' => 100_000,
        'output_tokens' => 10_000, 'duration_ms' => 1, 'cost' => null, 'success' => true, 'user_id' => $u->id]);
    \App\Models\AiUsageLog::create(['feature' => 'translation', 'provider' => 'openai', 'model' => 'gpt-4o-mini', 'input_tokens' => 1,
        'output_tokens' => 1, 'duration_ms' => 1, 'cost' => 0.05, 'success' => true, 'user_id' => $u->id]);

    expect(\App\Ai\Limits\FeatureLimits::spentToday('translation', $u))->toEqualWithDelta(0.2 + 0.1 + 0.05, 1e-9);
    config(['ai.limits.translation.daily_cost_per_user' => 0.30]);
    expect((new \App\Ai\Limits\FeatureLimits)->refusal($u, 'translation'))->toContain('spending limit');
});

test('comment grouping is POST only, capped, and needs manage-polls on every delegation', function () {
    $fake = new \App\Ai\Testing\FakeAiClient(['comment_grouping' => 'Category 1: x']);
    $this->app->instance(\App\Ai\Contracts\AiClient::class, $fake);
    Comment::create(['content' => 'a remark', 'question_id' => $this->qA->id, 'user_id' => $this->host->id]);
    $local = User::factory()->withoutRole()->create();
    $local->grantPermission('manage-polls', $this->dB);

    $this->actingAs($local)->post(route('comments.categorize', $this->qA->id))->assertForbidden();
    $this->actingAs($this->host)->get('/comments/categorize/'.$this->qA->id)->assertStatus(405);

    config(['ai.limits.comment_grouping.per_minute' => 2]);
    for ($i = 0; $i < 6; $i++) {
        $this->actingAs($this->host)->post(route('comments.categorize', $this->qA->id));
    }
    expect($fake->calls)->toHaveCount(2);
});

// L4: a request of a user whose previous call of the feature still runs is refused before any check or call.
test('a parallel AI request of the same user is refused while the first one holds the lock', function () {
    $fake = new \App\Ai\Testing\FakeAiClient(['translation' => 'neu', 'critique' => 'ok', 'comment_grouping' => 'Category 1: x']);
    $this->app->instance(\App\Ai\Contracts\AiClient::class, $fake);
    $u = User::factory()->withoutRole()->create();
    $u->grantRole('translator', $this->dA);

    $held = \Illuminate\Support\Facades\Cache::lock('ai-run:translation:user:'.$u->id, 60);
    expect($held->get())->toBeTrue();
    $this->actingAs($u)->post(route('AItranslation', $this->qtA->id))->assertSessionHas('error', fn ($m) => str_contains($m, 'still running'));
    expect($fake->calls)->toBe([]);

    // Another user is not blocked by it, and the lock is free again once released.
    $other = User::factory()->withoutRole()->create();
    $other->grantRole('translator', $this->dA);
    $this->actingAs($other)->post(route('AItranslation', $this->qtA->id))->assertOk();
    $held->release();
    $this->actingAs($u)->post(route('AItranslation', $this->qtA->id))->assertOk();
    expect(collect($fake->calls)->where('feature', 'translation'))->toHaveCount(2);
});

test('the global slots bound how many capped calls run at once and are freed after a failed call', function () {
    config(['ai.concurrent_calls' => 2]);
    $limits = new \App\Ai\Limits\FeatureLimits;
    $u = User::factory()->create();
    $slots = [\Illuminate\Support\Facades\Cache::lock('ai-run:comment_grouping:slot:0', 60), \Illuminate\Support\Facades\Cache::lock('ai-run:comment_grouping:slot:1', 60)];
    array_map(fn ($l) => $l->get(), $slots);

    $ran = false;
    expect($limits->guarded($u, 'comment_grouping', fn () => null, function () use (&$ran) { $ran = true; }))->toContain('busy for everyone')
        ->and($ran)->toBeFalse();
    $slots[1]->release();

    expect(fn () => $limits->guarded($u, 'comment_grouping', fn () => null, fn () => throw new \App\Ai\Exceptions\AiFailed('down')))->toThrow(\App\Ai\Exceptions\AiFailed::class);
    expect($limits->guarded($u, 'comment_grouping', fn () => null, function () use (&$ran) { $ran = true; }))->toBeNull()
        ->and($ran)->toBeTrue();
    $slots[0]->release();
});

// M2: a tiny PDF with a 200 x 200 inch page must not be rendered (it would need gigabytes at the render resolution).
const BIG_PAGE_PDF = 'JVBERi0xLjQKMSAwIG9iago8PCAvVHlwZSAvQ2F0YWxvZyAvUGFnZXMgMiAwIFIgPj4KZW5kb2JqCjIgMCBvYmoKPDwgL1R5cGUgL1BhZ2VzIC9LaWRzIFszIDAgUl0gL0NvdW50IDEgPj4KZW5kb2JqCjMgMCBvYmoKPDwgL1R5cGUgL1BhZ2UgL1BhcmVudCAyIDAgUiAvTWVkaWFCb3ggWzAgMCAxNDQwMCAxNDQwMF0gL0NvbnRlbnRzIDQgMCBSID4+CmVuZG9iago0IDAgb2JqCjw8IC9MZW5ndGggMjkgPj4Kc3RyZWFtCjAgMCAxIHJnIDAgMCAxNDQwMCAxNDQwMCByZSBmCmVuZHN0cmVhbQplbmRvYmoKeHJlZgowIDUKMDAwMDAwMDAwMCA2NTUzNSBmIAowMDAwMDAwMDA5IDAwMDAwIG4gCjAwMDAwMDAwNTggMDAwMDAgbiAKMDAwMDAwMDExNSAwMDAwMCBuIAowMDAwMDAwMjA2IDAwMDAwIG4gCnRyYWlsZXIKPDwgL1NpemUgNSAvUm9vdCAxIDAgUiA+PgpzdGFydHhyZWYKMjg1CiUlRU9GCg==';

test('an oversized PDF page is refused at upload and at reading, a normal A4 PDF still renders', function () {
    if (! is_executable(trim((string) shell_exec('command -v pdftoppm')))) {
        $this->markTestSkipped('poppler-utils not installed');
    }
    $big = base64_decode(BIG_PAGE_PDF);
    expect(fn () => app(\App\Support\SheetBuilder::class)->build([$big]))->toThrow(\App\Ai\AnswerReading\SheetRejected::class, 'larger than A3')
        ->and(fn () => app(\App\Ai\AnswerReading\SheetPages::class)->images($big))->toThrow(\App\Ai\AnswerReading\SheetRejected::class, 'larger than A3');

    $a4 = \Barryvdh\DomPDF\Facade\Pdf::loadHTML('<p>one</p>')->setPaper('a4')->output();
    expect(app(\App\Support\SheetBuilder::class)->build([$a4])['pages'])->toBe(1);
    $images = app(\App\Ai\AnswerReading\SheetPages::class)->images($a4);
    $size = getimagesizefromstring(base64_decode($images[0]->base64));
    expect(max($size[0], $size[1]))->toBe((int) config('ai.answer_reading.render_px'));
});

test('poppler runs under a memory cap, with prlimit or a ulimit wrapper', function () {
    config(['ai.answer_reading.poppler_memory_bytes' => 1048576, 'ai.answer_reading.prlimit' => '/nonexistent/prlimit']);
    expect(\App\Ai\AnswerReading\Poppler::capped(['pdfinfo', 'x.pdf']))->toBe(['bash', '-c', 'ulimit -v 1024 && exec "$@"', 'poppler', 'pdfinfo', 'x.pdf']);
    if (is_executable('/usr/bin/prlimit')) {
        config(['ai.answer_reading.prlimit' => '/usr/bin/prlimit']);
        expect(\App\Ai\AnswerReading\Poppler::capped(['pdfinfo', 'x.pdf']))->toBe(['/usr/bin/prlimit', '--as=1048576', '--', 'pdfinfo', 'x.pdf']);
    }
    config(['ai.answer_reading.poppler_memory_bytes' => 0]);
    expect(\App\Ai\AnswerReading\Poppler::capped(['pdfinfo']))->toBe(['pdfinfo']);
});

test('page sizes are parsed from per-page, single-page and odd pdfinfo output', function () {
    $sizes = fn (string $out) => \App\Ai\AnswerReading\Poppler::pageSizes($out);
    expect($sizes("Pages:          2\nPage    1 size:  595.276 x 841.89 pts (A4)\nPage    1 rot:   0\nPage    2 size:  14400 x 200 pts\n"))
        ->toBe([1 => [595.276, 841.89], 2 => [14400.0, 200.0]])
        ->and($sizes("Page size:      612 x 792 pts (letter)\n"))->toBe([1 => [612.0, 792.0]])
        ->and($sizes("Page    1 size:  -5 x 1e9 pts\nPage size: lots\n"))->toBe([])
        ->and($sizes("Title: Page    1 size:  1 x 1 pts\n"))->toBe([])
        ->and($sizes(''))->toBe([]);
});

// L9: scratch folders a killed request left behind are pruned after an hour; the read's time limit covers its timeouts.
test('leftover answer-reading scratch entries older than an hour are pruned by the scheduled command', function () {
    $root = \App\Ai\AnswerReading\TempFiles::root();
    \Illuminate\Support\Facades\File::ensureDirectoryExists("$root/zz-old");
    file_put_contents("$root/zz-old/sheet.pdf", 'x');
    touch("$root/zz-old", time() - 7200);
    \Illuminate\Support\Facades\File::ensureDirectoryExists("$root/zz-new");

    $this->artisan('answer-reading:prune')->assertSuccessful();
    expect(is_dir("$root/zz-old"))->toBeFalse()->and(is_dir("$root/zz-new"))->toBeTrue();
    \Illuminate\Support\Facades\File::deleteDirectory("$root/zz-new");

    $events = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events());
    expect($events->contains(fn ($e) => str_contains((string) $e->command, 'answer-reading:prune') && $e->expression === '0 * * * *'))->toBeTrue();

    config(['ai.timeout' => 30, 'ai.retries' => 1, 'ai.answer_reading.poppler_timeout' => 20]);
    expect(\App\Ai\AnswerReading\TempFiles::readTimeLimit())->toBe(2 * 20 + 30 * 2 * 2 + 30);
});

// L1: PDF generation writes a file and the row's file_path, so a GET (a link, an <img>, a prefetch) must not trigger it.
test('question and translation pdf generation refuse GET and need the write permission', function () {
    $this->actingAs($this->host)->get('/questions/generate-pdf/'.$this->qA->id)->assertStatus(405);
    $this->actingAs($this->host)->get('/translationPDF/'.$this->qtA->id)->assertStatus(405);
    expect($this->qA->fresh()->file_path)->toBeNull()->and($this->qtA->fresh()->file_path)->toBeNull();

    $u = User::factory()->withoutRole()->create();
    $u->grantPermission('comment', $this->dA);
    $this->actingAs($u)->post('/translationPDF/'.$this->qtA->id)->assertForbidden();
    $this->actingAs($u)->post('/questions/generate-pdf/'.$this->qA->id)->assertForbidden();
});

// L2: self sign-up is off unless the owner opens it, and the provisioner never takes over an existing address.
test('registration is closed by default: the page and the livewire action 404 and the link is hidden', function () {
    expect(config('olym.registration_open'))->toBeFalse();
    $this->get('/register')->assertNotFound();
    \Livewire\Volt\Volt::test('pages.auth.register')->assertStatus(404);
    $this->get('/')->assertDontSee('/register');

    config(['olym.registration_open' => true]);
    $this->get('/register')->assertOk();
    // A form loaded while sign-up was open cannot be submitted after it closes.
    $page = \Livewire\Volt\Volt::test('pages.auth.register')
        ->set('name', 'X')->set('email', 'x@example.com')->set('password', 'password')->set('password_confirmation', 'password');
    config(['olym.registration_open' => false]);
    $page->call('register')->assertStatus(404);
    expect(User::where('email', 'x@example.com')->exists())->toBeFalse();
});

test('provisioning skips a test address that already belongs to a user instead of reusing it', function () {
    $squatter = User::factory()->withoutRole()->create(['email' => 'USA-10@'.config('olym.provision.account_domain'), 'password' => 'squatter-pass']);
    $hash = $squatter->password;

    $out = app(\App\Support\TestAccountProvisioner::class)->provision('USA', 'leader', null);

    expect($out['accounts'][0]['email'])->toBe('usa-11@'.config('olym.provision.account_domain'))
        ->and($out['delegation'])->toBe('USA-11');
    $squatter->refresh();
    expect($squatter->password)->toBe($hash)->and($squatter->expires_at)->toBeNull()->and(\Illuminate\Support\Facades\DB::table(config('permission.table_names.model_has_roles'))->where('model_id', $squatter->id)->count())->toBe(0);
});

// L3: a section title or serial with quotes, slashes or line breaks must not reach Content-Disposition as is.
test('submission downloads use a safe filename built from the serial and section title', function () {
    \Illuminate\Support\Facades\Storage::fake('public');
    \Illuminate\Support\Facades\Storage::disk('public')->put('submissions/a.pdf', '%PDF-1.4 test');
    $student = \App\Models\Student::factory()->create(['serialNo' => 'MIN"01', 'delegation_id' => $this->dA->id]);
    $sec = Section::factory()->create(['title' => "Alg/eb\\ra\"; x=\r\nÉté"]);
    $s = \App\Models\Submission::create(['student_id' => $student->id, 'section_id' => $sec->id, 'file' => 'submissions/a.pdf']);

    $r = $this->actingAs($this->host)->get(route('submissions.download', $s->id))->assertOk();
    expect($r->headers->get('Content-Disposition'))->toBe('attachment; filename=MIN-01_Alg-eb-ra-x-Ete.pdf');

    $sec->update(['title' => '???']);
    $student->update(['serialNo' => '']);
    expect($this->actingAs($this->host)->get(route('submissions.download', $s->id))->headers->get('Content-Disposition'))
        ->toBe('attachment; filename=submission-'.$s->id.'.pdf');
    expect(\App\Support\DownloadName::make([str_repeat('a', 300)], '.csv'))->toHaveLength(124);
});

// L5: the per-delegation unique index is built by copy and swap, keeping each delegation's earliest vote.
test('the votes migration keeps the earliest vote per poll and delegation when duplicates exist', function () {
    $migration = require database_path('migrations/2026_12_02_000000_make_votes_per_delegation.php');
    $migration->down();

    $poll = \App\Models\Poll::factory()->create();
    [$o1, $o2, $o3] = \App\Models\Option::factory()->count(3)->create(['poll_id' => $poll->id])->all();
    $a1 = User::factory()->withoutRole()->create();
    $a1->grantRole('leader', $this->dA);
    $a2 = User::factory()->withoutRole()->create();
    $a2->grantRole('leader', $this->dA);
    $b1 = User::factory()->withoutRole()->create();
    $b1->grantRole('leader', $this->dB);
    $at = fn ($t) => ['created_at' => $t, 'updated_at' => $t];
    \Illuminate\Support\Facades\DB::table('votes')->insert([
        ['user_id' => $a1->id, 'option_id' => $o1->id] + $at('2026-01-02 10:00:00'),
        ['user_id' => $a2->id, 'option_id' => $o2->id] + $at('2026-01-02 09:00:00'),
        ['user_id' => $a1->id, 'option_id' => $o3->id] + $at('2026-01-02 09:00:00'),
        ['user_id' => $b1->id, 'option_id' => $o3->id] + $at('2026-01-03 00:00:00'),
    ]);
    \Illuminate\Support\Facades\DB::table('options')->where('id', $o1->id)->update(['voter_id' => (string) $b1->id]);

    $migration->up();

    $votes = \Illuminate\Support\Facades\DB::table('votes')->orderBy('delegation_id')->get();
    expect($votes)->toHaveCount(2)
        ->and([(int) $votes[0]->delegation_id, (int) $votes[0]->option_id, (int) $votes[0]->user_id])->toBe([$this->dA->id, $o2->id, $a2->id])
        ->and([(int) $votes[1]->delegation_id, (int) $votes[1]->option_id])->toBe([$this->dB->id, $o3->id]);
});

// L6: every down() drops its indexes before the columns, so a full rollback works on SQLite.
test('all migrations run up and roll back fully on a fresh sqlite file', function () {
    $file = tempnam(sys_get_temp_dir(), 'olym-rollback-');
    $default = config('database.default');
    config(['database.connections.rollback_probe' => ['driver' => 'sqlite', 'database' => $file, 'prefix' => '', 'foreign_key_constraints' => true]]);
    try {
        expect(\Illuminate\Support\Facades\Artisan::call('migrate', ['--database' => 'rollback_probe', '--force' => true]))->toBe(0);
        expect(\Illuminate\Support\Facades\Schema::connection('rollback_probe')->hasTable('audit_events'))->toBeTrue();
        expect(\Illuminate\Support\Facades\Artisan::call('migrate:reset', ['--database' => 'rollback_probe', '--force' => true]))->toBe(0);
        // questions_logs comes from a guarded pre-branch migration whose down() is empty on purpose (the table may predate it).
        $left = collect(\Illuminate\Support\Facades\Schema::connection('rollback_probe')->getTableListing())
            ->map(fn ($t) => \Illuminate\Support\Str::afterLast($t, '.'))
            ->reject(fn ($t) => in_array($t, ['migrations', 'questions_logs'], true));
        expect($left->values()->all())->toBe([]);
    } finally {
        \Illuminate\Support\Facades\DB::purge('rollback_probe');
        config(['database.default' => $default]);
        \Illuminate\Support\Facades\DB::setDefaultConnection($default);
        @unlink($file);
    }
});

// L7: a test account whose expiry passed is logged out on its next request, before the sweep deletes it.
test('an expired test account with a live session is logged out and sent to the login page', function () {
    $u = User::factory()->withoutRole()->create();
    $u->grantRole('leader', $this->dA);
    $u->forceFill(['expires_at' => now()->addHour()])->save();
    $this->actingAs($u)->get('/dashboard')->assertOk();

    $this->travel(2)->hours();
    $this->get('/dashboard')->assertRedirect(route('login'))->assertSessionHas('status', 'Your test account has expired.');
    $this->assertGuest();
    $this->get(route('login'))->assertSee('Your test account has expired.');

    $this->actingAs($u)->postJson(route('comments.store', $this->qA->id), ['content' => 'x'])->assertUnauthorized();
    expect(Comment::count())->toBe(0);
});

// L1: header and footer PDF generation write a file and the row's pdf_path, so a GET must not trigger it.
test('header and footer pdf generation refuse GET', function () {
    foreach (['header', 'footer'] as $kind) {
        \App\Models\Addition::updateOrCreate(['type' => $kind], ['content' => '<p>x</p>', 'pdf_path' => null]);
        $this->actingAs($this->host)->get("/additions/generate-{$kind}-pdf")->assertStatus(405);
        expect(\App\Models\Addition::where('type', $kind)->first()->pdf_path)->toBeNull();
    }
});

// M1: the translation compare steps and answer sheet reading are capped AI calls too, so they run under the same per-user lock.
test('a held lock refuses a compare step and an answer sheet read before any AI call', function () {
    $fake = new \App\Ai\Testing\FakeAiClient(['translation' => '<p>x</p>', 'answer_reading' => '{"answers":[]}']);
    $this->app->instance(\App\Ai\Contracts\AiClient::class, $fake);
    $u = User::factory()->withoutRole()->create();
    $u->grantRole('translator', $this->dA);
    $u->grantPermission('grade', $this->dA);
    config(['ai.features.translation.provider' => 'openai', 'prism.providers.openai.api_key' => 'k']);
    foreach (['gpt-4o-mini', 'gpt-4o'] as $m) {
        \App\Models\AiFeatureModel::create(['feature' => 'translation', 'provider' => 'openai', 'model' => $m, 'is_default' => $m === 'gpt-4o-mini']);
    }

    $held = \Illuminate\Support\Facades\Cache::lock('ai-run:translation:user:'.$u->id, 60);
    expect($held->get())->toBeTrue();
    $c = \Livewire\Livewire::actingAs($u)->test(\App\Livewire\TranslationCompare::class, ['questionTranslationId' => $this->qtA->id]);
    $c->set('selected', ['openai|gpt-4o-mini', 'openai|gpt-4o'])->call('start')->assertSet('notice', null);
    $c->call('step')->assertSet('columns.0.status', 'failed')->assertSee('still running');
    $held->release();

    \Illuminate\Support\Facades\Storage::fake('public');
    \Illuminate\Support\Facades\Storage::disk('public')->put('submissions/s.png', "\x89PNG\r\n\x1a\n body");
    $student = \App\Models\Student::factory()->create(['delegation_id' => $this->dA->id]);
    $sub = \App\Models\Submission::create(['student_id' => $student->id, 'section_id' => $this->secA->id, 'file' => 'submissions/s.png']);
    $held = \Illuminate\Support\Facades\Cache::lock('ai-run:answer_reading:user:'.$u->id, 60);
    expect($held->get())->toBeTrue();
    $this->actingAs($u)->post(route('moderation.readSheet', [$this->dA->id, $this->secA->id, $sub->id]))
        ->assertSessionHas('error', fn ($m) => str_contains($m, 'still running'));
    $held->release();

    expect($fake->calls)->toBe([])->and(\App\Models\AnswerReading::count())->toBe(0);
});

// L2: pages send the security headers and a CSP whose nonce is the one on the page's inline scripts.
test('web pages send security headers and a nonce CSP that matches the inline scripts', function () {
    $res = $this->actingAs($this->host)->get(route('questions.editor', $this->qA->id))->assertOk();
    $csp = $res->headers->get('Content-Security-Policy');
    expect($res->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($res->headers->get('Referrer-Policy'))->toBe('strict-origin-when-cross-origin')
        ->and($res->headers->get('X-Frame-Options'))->toBe('DENY')
        ->and($csp)->toContain("default-src 'self'")->toContain("object-src 'none'")->toContain("frame-ancestors 'none'")
        ->toContain("base-uri 'self'")->toContain("form-action 'self'")->toContain('https://cdn.ckeditor.com');
    preg_match("/'nonce-([^']+)'/", $csp, $m);
    expect($m[1] ?? '')->not->toBe('');
    $html = $res->getContent();
    expect($html)->toContain('<script nonce="'.$m[1].'">');
    preg_match_all('/<script(?![^>]*\bsrc=)[^>]*>/', $html, $inline);
    foreach ($inline[0] as $tag) {
        expect($tag)->toContain('nonce="'.$m[1].'"');
    }
    expect($html)->not->toMatch('/\son(click|submit|mouseover|mouseout)="/i');

    // A second request gets a fresh nonce.
    $again = $this->actingAs($this->host)->get(route('questions.editor', $this->qA->id))->headers->get('Content-Security-Policy');
    expect($again)->not->toContain($m[1]);
});

test('the csp is report-only or off by config, files get no csp and may be framed by the site', function () {
    config(['olym.csp.report_only' => true]);
    $res = $this->actingAs($this->host)->get('/dashboard');
    expect($res->headers->has('Content-Security-Policy'))->toBeFalse()
        ->and($res->headers->get('Content-Security-Policy-Report-Only'))->toContain("default-src 'self'");

    config(['olym.csp.enabled' => false, 'olym.csp.report_only' => false]);
    $res = $this->actingAs($this->host)->get('/dashboard');
    expect($res->headers->has('Content-Security-Policy'))->toBeFalse()
        ->and($res->headers->get('X-Content-Type-Options'))->toBe('nosniff');

    config(['olym.csp.enabled' => true]);
    @mkdir(public_path('pdfs/additions'), 0775, true);
    file_put_contents(public_path('pdfs/additions/csp-test.pdf'), '%PDF-1.4 test');
    try {
        $res = $this->actingAs($this->host)->get('/pdfs/additions/csp-test.pdf')->assertOk();
        expect($res->headers->has('Content-Security-Policy'))->toBeFalse()
            ->and($res->headers->get('X-Frame-Options'))->toBe('SAMEORIGIN')
            ->and($res->headers->get('X-Content-Type-Options'))->toBe('nosniff');
    } finally {
        @unlink(public_path('pdfs/additions/csp-test.pdf'));
    }
});

test('the reverb websocket is allowed in connect-src only when live updates are on', function () {
    config(['olym.live' => ['enabled' => true, 'key' => 'k', 'host' => 'live.example.org', 'port' => 8080, 'scheme' => 'https']]);
    expect($this->actingAs($this->host)->get('/dashboard')->headers->get('Content-Security-Policy'))
        ->toContain("connect-src 'self' wss://live.example.org:8080;");
    config(['olym.live' => ['enabled' => false, 'key' => null, 'host' => null, 'port' => null, 'scheme' => null]]);
    expect($this->actingAs($this->host)->get('/dashboard')->headers->get('Content-Security-Policy'))
        ->toContain("connect-src 'self';");
});

// Re-verify M1: the /pdfs folder allowlist is checked on the resolved path, so ../ cannot reach other folders.
test('pdfs outside the shared folders cannot be reached through ../ in any encoding', function () {
    @mkdir(public_path('pdfs/questions'), 0777, true);
    @mkdir(public_path('pdfs/questions_translated'), 0777, true);
    file_put_contents(public_path('pdfs/questions_translated/zz-private.pdf'), '%PDF-1.4 private');
    file_put_contents(public_path('pdfs/questions/zz-shared.pdf'), '%PDF-1.4 shared');
    $u = User::factory()->withoutRole()->create();
    $u->grantRole('participant', $this->dB);

    try {
        foreach (['questions/..%2Fquestions_translated/zz-private.pdf', 'questions/%2e%2e/questions_translated/zz-private.pdf',
            'questions/%252e%252e%252fquestions_translated/zz-private.pdf', 'questions_translated/zz-private.pdf'] as $path) {
            $this->actingAs($u)->get('/pdfs/'.$path)->assertNotFound();
        }
        $this->actingAs($u)->get('/pdfs/questions/zz-shared.pdf')->assertOk();
    } finally {
        @unlink(public_path('pdfs/questions_translated/zz-private.pdf'));
        @unlink(public_path('pdfs/questions/zz-shared.pdf'));
    }
});

// Re-verify L2: error responses from later web middleware carry the security headers too.
test('a 403 from the read-only guard still carries the security headers', function () {
    $u = User::factory()->readOnly()->create();
    $res = $this->actingAs($u)->post(route('comments.store', $this->qA->id), ['content' => '<p>x</p>']);
    $res->assertForbidden();
    expect($res->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($res->headers->get('X-Frame-Options'))->not->toBeNull();
});

// Re-verify L3/L4: ids are stripped from user html; the question PDF button shows only to users who may use it.
test('user html loses its ids and the generate pdf button is hidden without global set-questions', function () {
    expect(\App\Support\RichText::clean('<p id="delete-poll-1" class="c">x</p>'))->not->toContain('id=')->toContain('class="c"');

    $leader = User::factory()->withoutRole()->create();
    $leader->grantRole('leader', $this->dB);
    $editor = route('questions.editor', $this->qA->id);
    $pdf = route('questions.generate-pdf', ['id' => $this->qA->id]);
    $leaderPage = $this->actingAs($leader)->get($editor);
    if ($leaderPage->status() === 200) {
        expect($leaderPage->getContent())->not->toContain($pdf);
    }
    expect($this->actingAs($this->host)->get($editor)->assertOk()->getContent())->toContain($pdf);
});

// Re-verify: the https-upgrade meta tag follows the same rule as the forced scheme.
test('the upgrade-insecure-requests meta tag is sent only for an https site', function () {
    config(['app.force_https' => null, 'app.url' => 'http://localhost:8088']);
    expect($this->actingAs($this->host)->get('/dashboard')->getContent())->not->toContain('upgrade-insecure-requests');
    config(['app.url' => 'https://olym.example']);
    expect($this->actingAs($this->host)->get('/dashboard')->getContent())->toContain('upgrade-insecure-requests');
});

// Re-verify: a poppler run that times out is refused as a bad sheet, not a 500.
test('a poppler timeout while reading a sheet is a clean refusal', function () {
    \Illuminate\Support\Facades\Process::fake(fn () => throw new \Symfony\Component\Process\Exception\ProcessTimedOutException(
        new \Symfony\Component\Process\Process(['pdftoppm']), \Symfony\Component\Process\Exception\ProcessTimedOutException::TYPE_GENERAL));
    $pages = app(\App\Ai\AnswerReading\SheetPages::class);
    $call = fn () => (fn () => $this->renderPdf('%PDF-1.4'))->call($pages);
    expect($call)->toThrow(\App\Ai\AnswerReading\SheetRejected::class);
});
