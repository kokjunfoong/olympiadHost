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
