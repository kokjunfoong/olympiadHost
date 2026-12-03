<?php

use App\Livewire\TranslationQuestionList;
use App\Models\Delegation;
use App\Models\QuestionTranslation;
use App\Models\Section;
use App\Models\Translation;
use App\Models\User;
use Database\Factories\QuestionFactory;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    File::ensureDirectoryExists(public_path('pdfs'));
    $this->preexisting = collect(File::allFiles(public_path('pdfs')))->map->getPathname()->all();

    $this->delegation = Delegation::factory()->create(['name' => 'Narnia']);
    $this->section = Section::factory()->create();
    $this->other = Section::factory()->create();
    $this->question = QuestionFactory::new()->create(['section_id' => $this->section->id]);
    $this->translation = Translation::factory()->create(['delegation_id' => $this->delegation->id]);
    $this->qt = QuestionTranslation::factory()->create(['translation_id' => $this->translation->id, 'question_id' => $this->question->id, 'content' => '<p>draft</p>']);
    $this->leader = User::factory()->create(['role_id' => 3, 'team' => 'Narnia']);
    $this->examiner = User::factory()->create(['role_id' => 4, 'team' => 'Narnia']);
    $this->host = User::factory()->create(['role_id' => 1]);
    $this->finalise = route('translations.finaliseSection', [$this->translation->id, $this->section->id]);
    $this->reopen = route('translations.reopenSection', [$this->translation->id, $this->section->id]);
});

afterEach(function () {
    foreach (File::allFiles(public_path('pdfs')) as $file) {
        if (! in_array($file->getPathname(), $this->preexisting, true)) {
            File::delete($file->getPathname());
        }
    }
});

function finalSave($test, User $user, string $content = '<p>changed</p>')
{
    return $test->actingAs($user)->put(route('translations.update', $test->qt->id), ['content' => $content, 'base_updated_at' => $test->qt->fresh()->versionToken()]);
}

test('a member with translate can finalise a section; others cannot', function () {
    $stranger = User::factory()->create(['role_id' => 3, 'team' => 'Atlantis']);
    $viewer = User::factory()->readOnly()->create();

    $this->actingAs($stranger)->post($this->finalise)->assertForbidden();
    $this->actingAs($viewer)->post($this->finalise)->assertForbidden();
    expect($this->translation->isFinal($this->section->id))->toBeFalse();

    $this->actingAs($this->examiner)->post($this->finalise)->assertRedirect()->assertSessionHas('success');
    expect($this->translation->isFinal($this->section->id))->toBeTrue()
        ->and($this->translation->isFinal($this->other->id))->toBeFalse()
        ->and($this->translation->finalisations()->first()->finalised_by)->toBe($this->examiner->id);
});

test('finalising twice keeps one row', function () {
    $this->actingAs($this->leader)->post($this->finalise);
    $this->actingAs($this->examiner)->post($this->finalise)->assertSessionHas('success');

    expect($this->translation->finalisations()->count())->toBe(1);
});

test('a final translation cannot be edited over HTTP', function () {
    $this->actingAs($this->leader)->post($this->finalise);

    foreach ([$this->leader, $this->examiner, $this->host] as $user) {
        finalSave($this, $user)->assertForbidden();
    }
    expect($this->qt->fresh()->content)->toBe('<p>draft</p>');
});

test('a final translation is read-only through Livewire too', function () {
    $this->actingAs($this->leader)->post($this->finalise);
    $other = QuestionFactory::new()->create(['section_id' => $this->section->id]);

    Livewire::actingAs($this->leader)->test(TranslationQuestionList::class, ['translation' => $this->translation, 'section' => $this->section])
        ->call('createTranslation', $other->id)->assertForbidden();
    Livewire::actingAs($this->leader)->test(TranslationQuestionList::class, ['translation' => $this->translation, 'section' => $this->section])
        ->call('deleteTranslation', $this->question->id)->assertForbidden();

    expect(QuestionTranslation::count())->toBe(1);
});

test('the AI translation is refused on a final translation and the editor says read-only', function () {
    $this->actingAs($this->leader)->post($this->finalise);

    $this->post(route('AItranslation', $this->qt->id))->assertRedirect(route('question-translation.editor', $this->qt->id))
        ->assertSessionHas('error');
    $this->get(route('question-translation.editor', $this->qt->id))->assertOk()->assertSee('final, read-only');
});

test('another section of the same translation stays editable', function () {
    $this->actingAs($this->leader)->post($this->finalise);
    $q2 = QuestionFactory::new()->create(['section_id' => $this->other->id]);
    $qt2 = QuestionTranslation::factory()->create(['translation_id' => $this->translation->id, 'question_id' => $q2->id]);

    $this->put(route('translations.update', $qt2->id), ['content' => '<p>ok</p>', 'base_updated_at' => $qt2->versionToken()])->assertRedirect();
    expect($qt2->fresh()->content)->toBe('<p>ok</p>');
});

test('only the host or the delegation leader can reopen', function () {
    $this->actingAs($this->leader)->post($this->finalise);

    $this->actingAs($this->examiner)->post($this->reopen)->assertForbidden();
    expect($this->translation->isFinal($this->section->id))->toBeTrue();

    $this->actingAs($this->leader)->post($this->reopen)->assertSessionHas('success');
    expect($this->translation->isFinal($this->section->id))->toBeFalse();
    finalSave($this, $this->examiner)->assertRedirect();
    expect($this->qt->fresh()->content)->toBe('<p>changed</p>');

    $this->actingAs($this->examiner)->post($this->finalise);
    $this->actingAs($this->host)->post($this->reopen)->assertSessionHas('success');
    expect($this->translation->isFinal($this->section->id))->toBeFalse();
});

test('a leader of another delegation cannot reopen', function () {
    $rival = User::factory()->create(['role_id' => 3, 'team' => 'Atlantis']);
    Delegation::factory()->create(['name' => 'Atlantis']);
    $this->actingAs($this->leader)->post($this->finalise);

    $this->actingAs($rival)->post($this->reopen)->assertForbidden();
    expect($this->translation->isFinal($this->section->id))->toBeTrue();
});

test('finalising all sections makes the olympiad final and reopening clears it', function () {
    $this->actingAs($this->leader)->post(route('translations.finalise', $this->translation->id))->assertSessionHas('success');
    expect($this->translation->isFinalOlympiad())->toBeTrue()->and($this->translation->finalisations()->count())->toBe(2);

    $this->actingAs($this->host)->post(route('translations.reopen', $this->translation->id));
    expect($this->translation->isFinalOlympiad())->toBeFalse()->and($this->translation->finalisations()->count())->toBe(0);
});

test('stored pdfs are marked final, and reopening drops them', function () {
    $this->actingAs($this->leader)->post($this->finalise);

    $path = Storage::disk('private_pdfs')->path($this->qt->fresh()->file_path);
    expect(is_file($path))->toBeTrue()
        ->and(str_contains(File::get(resource_path('views/pdf_layouts/pdf_template_question.blade.php')), 'pdf.final'))->toBeTrue();

    $view = view('pdf_layouts/pdf_template_question', ['question' => $this->qt, 'title' => 'T', 'final' => true])->render();
    $draft = view('pdf_layouts/pdf_template_question', ['question' => $this->qt, 'title' => 'T', 'final' => false])->render();
    expect($view)->toContain('FINAL')->and($draft)->not->toContain('FINAL');

    $this->actingAs($this->leader)->post($this->reopen);
    expect(is_file($path))->toBeFalse()->and($this->qt->fresh()->file_path)->toBeNull();
});

test('the section pdf download is named and marked final only for a final section', function () {
    $url = route('downloads.downloadTranslatedPdf', [$this->translation->id, $this->section->id]);

    $this->actingAs($this->leader)->get($url)->assertHeader('content-disposition', 'attachment; filename=translated-section-'.$this->section->id.'.pdf');
    $this->post($this->finalise);
    $this->get($url)->assertHeader('content-disposition', 'attachment; filename=translated-section-'.$this->section->id.'-final.pdf');
});

test('the host dashboard lists which delegations finalised', function () {
    $this->actingAs($this->leader)->post($this->finalise);

    $this->actingAs($this->host)->get(route('dashboard'))->assertOk()->assertSee('Narnia')->assertSee('1 / 2');
    $this->actingAs($this->leader)->get(route('dashboard'))->assertOk()->assertDontSee('Final sections');
});

test('the section page shows the state and the right buttons', function () {
    $list = route('translations.questions', [$this->translation->id, $this->section->id]);

    $this->actingAs($this->examiner)->get($list)->assertSee('Draft')->assertSee('Mark final')->assertDontSee('Reopen');
    $this->post($this->finalise);
    $this->actingAs($this->examiner)->get($list)->assertSee('Final')->assertDontSee('Mark final')->assertDontSee('Update Translation')->assertDontSee('Delete Translation');
    $this->actingAs($this->leader)->get($list)->assertSee('Reopen');
});
