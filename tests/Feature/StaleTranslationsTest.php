<?php

use App\Livewire\TranslationQuestionList;
use App\Models\Delegation;
use App\Models\Question;
use App\Models\QuestionLog;
use App\Models\QuestionTranslation;
use App\Models\Section;
use App\Models\Translation;
use App\Models\User;
use Database\Factories\QuestionFactory;
use Livewire\Livewire;
use Tests\Support\QueryCounter;

beforeEach(function () {
    $this->delegation = Delegation::factory()->create(['name' => 'Narnia']);
    $this->otherDelegation = Delegation::factory()->create(['name' => 'Atlantis']);
    $this->section = Section::factory()->create();
    $this->question = QuestionFactory::new()->create([
        'section_id' => $this->section->id,
        'title' => 'TITLE-BEFORE',
        'content' => '<p>ORIGINAL-BODY</p>',
        'max_marks' => 10,
    ]);
    $this->translation = Translation::factory()->create(['delegation_id' => $this->delegation->id, 'language' => 'French']);
    $this->otherTranslation = Translation::factory()->create(['delegation_id' => $this->otherDelegation->id, 'language' => 'Malay']);
    $this->host = User::factory()->create(['role_id' => 1]);
    $this->leader = User::factory()->create(['role_id' => 3, 'team' => 'Narnia']);
    $this->rival = User::factory()->create(['role_id' => 3, 'team' => 'Atlantis']);
});

function stampTranslation(Question $question, Translation $translation, string $content = '<p>Traduction</p>'): QuestionTranslation
{
    $qt = QuestionTranslation::factory()->create([
        'question_id' => $question->id,
        'translation_id' => $translation->id,
        'content' => $content,
    ]);
    $qt->stampSource();

    return $qt->fresh();
}

function editContent($test, Question $question, string $content): void
{
    $test->actingAs($test->host)->post(route('questions.save-content', $question->id), ['content' => $content])->assertRedirect();
}

function sinceUrl(Question $question, int $since): string
{
    return '/questions/'.$question->id.'/logs?since='.$since;
}

test('editing the English content or title flags a checked translation', function () {
    editContent($this, $this->question, '<p>STAMP-BODY</p>');
    $qt = stampTranslation($this->question, $this->translation);
    $stampId = $qt->source_log_id;
    expect($qt->isOutdated())->toBeFalse()->and($stampId)->not->toBeNull();

    editContent($this, $this->question, '<p>NEW-BODY</p>');
    $qt->refresh();
    expect($qt->isOutdated())->toBeTrue()->and($qt->source_log_id)->toBe($stampId);

    $url = sinceUrl($this->question, $stampId);
    $this->actingAs($this->leader)->get(route('translations.questions', [$this->translation->id, $this->section->id]))
        ->assertOk()
        ->assertSee('The original (English) changed since this was translated')
        ->assertSee($url, false)
        ->assertSee('Mark as checked');
    $this->actingAs($this->leader)->get(route('question-translation.editor', $qt))
        ->assertOk()
        ->assertSee('The original (English) changed since this was translated')
        ->assertSee($url, false)
        ->assertSee('Mark as checked');

    $page = $this->actingAs($this->leader)->get(route('questions.logs', ['question' => $this->question, 'since' => $stampId]));
    $page->assertOk()->assertSee('data-since-diff="'.$stampId.'"', false);
    $panel = str($page->getContent())->between('data-since-diff="'.$stampId.'"', 'data-since-diff-end')->value();
    expect($panel)->toContain('STAMP-BODY')->toContain('NEW-BODY')->not->toContain('ORIGINAL-BODY');

    $titleQt = stampTranslation($this->question, $this->otherTranslation);
    expect($titleQt->isOutdated())->toBeFalse();
    $this->actingAs($this->host)->put(route('questions.updateTitle', $this->question), ['title' => 'TITLE-AFTER', 'max_marks' => 10])->assertRedirect();
    expect($titleQt->fresh()->isOutdated())->toBeTrue()->and($qt->fresh()->isOutdated())->toBeTrue();

    $titlePage = $this->actingAs($this->leader)->get(route('questions.logs', ['question' => $this->question, 'since' => $titleQt->source_log_id]));
    $titlePanel = str($titlePage->getContent())->between('data-since-diff="'.$titleQt->source_log_id.'"', 'data-since-diff-end')->value();
    expect($titlePanel)->toContain('TITLE-BEFORE')->toContain('TITLE-AFTER');
});

test('saving stamps the English the form showed, and a forged log id cannot choose it', function () {
    editContent($this, $this->question, '<p>STAMP-BODY</p>');
    $qt = stampTranslation($this->question, $this->translation, '<p>old translation</p>');
    $other = stampTranslation($this->question, $this->otherTranslation, '<p>malay</p>');
    $seen = $qt->source_log_id;
    editContent($this, $this->question, '<p>NEW-BODY</p>');
    $latest = QuestionTranslation::latestSourceLogId($this->question->id);
    expect($qt->fresh()->isOutdated())->toBeTrue()->and($other->fresh()->isOutdated())->toBeTrue()->and($seen)->not->toBe($latest);

    $this->actingAs($this->leader)->get(route('question-translation.editor', $qt))
        ->assertOk()
        ->assertSee('name="source_log_id" value="'.$latest.'"', false);

    $this->actingAs($this->leader)->put(route('translations.update', $qt->id), [
        'content' => '<p>nouvelle</p>',
        'base_updated_at' => $qt->fresh()->versionToken(),
        'source_log_id' => $seen,
    ])->assertRedirect();
    $qt->refresh();
    expect($qt->isOutdated())->toBeTrue()
        ->and($qt->content)->toBe('<p>nouvelle</p>')
        ->and($qt->source_log_id)->toBe($seen)
        ->and($other->fresh()->isOutdated())->toBeTrue();

    $this->actingAs($this->leader)->put(route('translations.update', $qt->id), [
        'content' => '<p>nouvelle2</p>',
        'base_updated_at' => $qt->fresh()->versionToken(),
        'source_log_id' => $latest,
    ])->assertRedirect();
    expect($qt->fresh()->isOutdated())->toBeFalse()->and($qt->fresh()->source_log_id)->toBe($latest);

    editContent($this, $this->question, '<p>NEWER-BODY</p>');
    $foreignQuestion = QuestionFactory::new()->create(['content' => '<p>foreign</p>']);
    editContent($this, $foreignQuestion, '<p>foreign-edited</p>');
    $foreignLog = QuestionLog::where('question_id', $foreignQuestion->id)->where('operation', 'update')->orderByDesc('id')->firstOrFail();
    $this->actingAs($this->leader)->put(route('translations.update', $qt->id), [
        'content' => '<p>nouvelle3</p>',
        'base_updated_at' => $qt->fresh()->versionToken(),
        'source_log_id' => $foreignLog->id,
    ])->assertRedirect();
    expect($qt->fresh()->source_log_id)->toBe(QuestionTranslation::latestSourceLogId($this->question->id))
        ->and($qt->fresh()->source_log_id)->not->toBe($foreignLog->id)
        ->and($qt->fresh()->isOutdated())->toBeFalse()
        ->and($other->fresh()->isOutdated())->toBeTrue();

    editContent($this, $this->question, '<p>NEWEST-BODY</p>');
    expect($qt->fresh()->isOutdated())->toBeTrue();
    $before = $qt->fresh()->content;
    $this->actingAs($this->leader)->from(route('question-translation.editor', $qt))
        ->post(route('translations.markChecked', $qt->id), ['source_log_id' => 999999])
        ->assertRedirect(route('question-translation.editor', $qt))
        ->assertSessionHas('success');
    $qt->refresh();
    expect($qt->content)->toBe($before)
        ->and($qt->isOutdated())->toBeFalse()
        ->and($qt->source_log_id)->toBe(QuestionTranslation::latestSourceLogId($this->question->id))
        ->and($other->fresh()->isOutdated())->toBeTrue();
});

test('saving unchanged English does not flag a checked translation', function () {
    editContent($this, $this->question, '<p>STAMP-BODY</p>');
    $qt = stampTranslation($this->question, $this->translation);
    $logs = QuestionLog::where('question_id', $this->question->id)->where('operation', 'update')->count();

    editContent($this, $this->question, '<p>STAMP-BODY</p>');

    expect(QuestionLog::where('question_id', $this->question->id)->where('operation', 'update')->count())->toBe($logs)
        ->and($qt->fresh()->isOutdated())->toBeFalse();
});

test('one outdated question uses the singular count', function () {
    expect(trans_choice('translation.questions_outdated', 1, ['count' => 1]))->toBe('1 question outdated')
        ->and(trans_choice('translation.questions_outdated', 2, ['count' => 2]))->toBe('2 questions outdated');

    app()->setLocale('es');
    expect(trans_choice('translation.questions_outdated', 1, ['count' => 1]))->toBe('1 pregunta desactualizada');
    app()->setLocale('en');
});

test('mark checked needs translate on that delegation and is refused while final', function () {
    editContent($this, $this->question, '<p>STAMP-BODY</p>');
    $qt = stampTranslation($this->question, $this->translation);
    $other = stampTranslation($this->question, $this->otherTranslation);
    editContent($this, $this->question, '<p>NEW-BODY</p>');

    $reader = User::factory()->readOnly()->create();
    $participant = User::factory()->withoutRole()->create();
    $participant->grantRole('participant', $this->delegation);

    $this->actingAs($reader)->post(route('translations.markChecked', $qt->id))->assertForbidden();
    $this->actingAs($participant)->post(route('translations.markChecked', $qt->id))->assertForbidden();
    $this->actingAs($this->rival)->post(route('translations.markChecked', $qt->id))->assertForbidden();
    expect($qt->fresh()->isOutdated())->toBeTrue()->and($other->fresh()->isOutdated())->toBeTrue();

    $this->actingAs($this->rival)->post(route('translations.markChecked', $other->id))->assertRedirect();
    expect($other->fresh()->isOutdated())->toBeFalse()->and($qt->fresh()->isOutdated())->toBeTrue();

    $this->actingAs($this->leader)->post(route('translations.finaliseSection', [$this->translation->id, $this->section->id]))->assertRedirect();
    $this->actingAs($this->leader)->post(route('translations.markChecked', $qt->id))->assertForbidden();
    expect($qt->fresh()->isOutdated())->toBeTrue();
    $this->actingAs($this->leader)->get(route('question-translation.editor', $qt))
        ->assertOk()
        ->assertSee('The original (English) changed since this was translated')
        ->assertDontSee('Mark as checked');

    $this->actingAs($this->leader)->post(route('translations.reopenSection', [$this->translation->id, $this->section->id]))->assertRedirect();
    $this->actingAs($this->leader)->post(route('translations.markChecked', $qt->id))->assertRedirect();
    expect($qt->fresh()->isOutdated())->toBeFalse();
});

test('a new translation is current, and creation or deletion logs do not flag it', function () {
    editContent($this, $this->question, '<p>STAMP-BODY</p>');
    Livewire::actingAs($this->leader)->test(TranslationQuestionList::class, [
        'translation' => $this->translation,
        'section' => $this->section,
    ])->call('createTranslation', $this->question->id);

    $qt = QuestionTranslation::where('translation_id', $this->translation->id)->where('question_id', $this->question->id)->firstOrFail();
    expect($qt->source_log_id)->toBe(QuestionTranslation::latestSourceLogId($this->question->id))
        ->and($qt->isOutdated())->toBeFalse();

    QuestionLog::create([
        'user_id' => $this->host->id,
        'question_id' => $this->question->id,
        'operation' => 'creation',
        'original_content' => null,
        'updated_content' => 'CREATION-ONLY-TEXT',
    ]);
    QuestionLog::create([
        'user_id' => $this->host->id,
        'question_id' => $this->question->id,
        'operation' => 'deletion',
        'original_content' => '<p>STAMP-BODY</p>',
        'updated_content' => null,
    ]);
    expect($qt->fresh()->isOutdated())->toBeFalse();

    $bare = QuestionFactory::new()->create(['section_id' => $this->section->id, 'content' => '<p>PLAIN-BODY</p>']);
    $fresh = stampTranslation($bare, $this->translation);
    expect($fresh->source_log_id)->toBeNull()->and($fresh->isOutdated())->toBeFalse();
    editContent($this, $bare, '<p>EDITED-BODY</p>');
    expect($fresh->fresh()->isOutdated())->toBeTrue();
    $this->actingAs($this->leader)->get(route('question-translation.editor', $fresh))
        ->assertSee(sinceUrl($bare, 0), false);
    $page = $this->actingAs($this->leader)->get(route('questions.logs', ['question' => $bare, 'since' => 0]));
    $panel = str($page->getContent())->between('data-since-diff="0"', 'data-since-diff-end')->value();
    expect($panel)->toContain('PLAIN-BODY')->toContain('EDITED-BODY');
});

test('backfill marks existing rows current and a later edit flags them', function () {
    editContent($this, $this->question, '<p>STAMP-BODY</p>');
    $this->actingAs($this->host)->put(route('questions.updateTitle', $this->question), ['title' => 'Lens renamed', 'max_marks' => 10]);
    $qt = QuestionTranslation::factory()->create([
        'question_id' => $this->question->id,
        'translation_id' => $this->translation->id,
        'source_log_id' => null,
    ]);
    $untouched = QuestionFactory::new()->create(['section_id' => $this->section->id]);
    $plain = QuestionTranslation::factory()->create([
        'question_id' => $untouched->id,
        'translation_id' => $this->translation->id,
        'source_log_id' => null,
    ]);
    expect($qt->isOutdated())->toBeTrue();

    QuestionTranslation::backfillSourceLogIds();

    expect($qt->fresh()->source_log_id)->toBe(QuestionTranslation::latestSourceLogId($this->question->id))
        ->and($qt->fresh()->isOutdated())->toBeFalse()
        ->and($plain->fresh()->source_log_id)->toBeNull()
        ->and($plain->fresh()->isOutdated())->toBeFalse();

    editContent($this, $this->question, '<p>AFTER-BACKFILL</p>');
    expect($qt->fresh()->isOutdated())->toBeTrue()->and($plain->fresh()->isOutdated())->toBeFalse();
});

test('a source log from another question cannot clear the flag or supply the diff', function () {
    editContent($this, $this->question, '<p>STAMP-BODY</p>');
    $qt = stampTranslation($this->question, $this->translation);
    editContent($this, $this->question, '<p>NEW-BODY</p>');

    $foreignQuestion = QuestionFactory::new()->create(['title' => 'FOREIGN-TITLE-ZZZ', 'content' => '<p>FOREIGN-BODY-ZZZ</p>']);
    editContent($this, $foreignQuestion, '<p>FOREIGN-BODY-EDITED</p>');
    $foreignLog = QuestionLog::where('question_id', $foreignQuestion->id)->where('operation', 'update')->orderByDesc('id')->firstOrFail();

    $qt->update(['source_log_id' => $foreignLog->id]);
    expect($qt->fresh()->isOutdated())->toBeTrue();

    $this->actingAs($this->leader)->get(route('questions.logs', ['question' => $this->question, 'since' => $foreignLog->id]))
        ->assertOk()
        ->assertDontSee('data-since-diff', false)
        ->assertDontSee('FOREIGN-BODY-ZZZ')
        ->assertDontSee('FOREIGN-TITLE-ZZZ');

    $this->actingAs($this->leader)->post(route('translations.markChecked', $qt->id), ['source_log_id' => $foreignLog->id])->assertRedirect();
    expect($qt->fresh()->source_log_id)->toBe(QuestionTranslation::latestSourceLogId($this->question->id))
        ->and($qt->fresh()->source_log_id)->not->toBe($foreignLog->id)
        ->and($qt->fresh()->isOutdated())->toBeFalse();
});

test('the overview counts outdated questions and the count query does not grow with them', function () {
    $sectionId = $this->section->id;
    $hostId = $this->host->id;
    $make = function (Translation $translation, int $outdated, int $current) use ($sectionId, $hostId) {
        for ($i = 0; $i < $outdated; $i++) {
            $question = QuestionFactory::new()->create(['section_id' => $sectionId]);
            QuestionLog::create([
                'user_id' => $hostId,
                'question_id' => $question->id,
                'operation' => 'update',
                'original_content' => '<p>old</p>',
                'updated_content' => '<p>new</p>',
            ]);
            QuestionTranslation::factory()->create([
                'question_id' => $question->id,
                'translation_id' => $translation->id,
                'source_log_id' => null,
            ]);
        }
        for ($i = 0; $i < $current; $i++) {
            $question = QuestionFactory::new()->create(['section_id' => $sectionId]);
            QuestionTranslation::factory()->create([
                'question_id' => $question->id,
                'translation_id' => $translation->id,
                'source_log_id' => null,
            ]);
        }
    };

    $make($this->translation, 3, 1);
    $make($this->otherTranslation, 0, 1);

    $this->actingAs($this->host)->get(route('translation.index'))->assertOk();
    $this->actingAs($this->leader)->get(route('translations.questions', [$this->translation->id, $this->section->id]))->assertOk();
    [, $smallOverview] = QueryCounter::count(fn () => $this->actingAs($this->host)->get(route('translation.index'))->assertOk()->assertSee('3 questions outdated')->assertDontSee('0 questions outdated'));
    [, $smallList] = QueryCounter::count(fn () => $this->actingAs($this->leader)->get(route('translations.questions', [$this->translation->id, $this->section->id]))->assertOk());

    $make($this->translation, 20, 0);

    [, $largeOverview] = QueryCounter::count(fn () => $this->actingAs($this->host)->get(route('translation.index'))->assertOk()->assertSee('23 questions outdated')->assertDontSee('0 questions outdated'));
    [, $largeList] = QueryCounter::count(fn () => $this->actingAs($this->leader)->get(route('translations.questions', [$this->translation->id, $this->section->id]))->assertOk());

    expect($largeOverview)->toBe($smallOverview)->and($largeList)->toBe($smallList);
});
