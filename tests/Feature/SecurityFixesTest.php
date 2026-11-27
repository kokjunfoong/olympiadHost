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
