<?php

use App\Models\Addition;
use App\Models\Question;
use App\Models\QuestionTranslation;
use App\Models\Section;
use App\Models\Translation;
use App\Models\User;
use Database\Factories\QuestionFactory;
use Illuminate\Support\Facades\File;

beforeEach(function () {
    $this->pdfDir = public_path('pdfs');
    File::ensureDirectoryExists($this->pdfDir);
    $this->before = collect(File::allFiles($this->pdfDir))->map->getPathname()->all();
    $this->before_dirs = File::directories($this->pdfDir);

    $this->section = Section::factory()->create(['title' => 'Algebra']);
    $this->question = QuestionFactory::new()->create(['section_id' => $this->section->id]);
    $this->translation = Translation::factory()->create();
    $this->qt = QuestionTranslation::factory()->create([
        'question_id' => $this->question->id,
        'translation_id' => $this->translation->id,
    ]);
    // Translated PDFs are drafts: only the owning delegation (or global translators) may fetch them.
    $this->user = User::factory()->create(['role_id' => 4, 'team' => $this->translation->delegation->name]);
    // Rendering a master question PDF is a set-questions action.
    $this->host = User::factory()->withoutRole()->create();
    $this->host->grantRole('host');
});

afterEach(function () {
    foreach (File::allFiles($this->pdfDir) as $file) {
        if (! in_array($file->getPathname(), $this->before, true)) {
            File::delete($file->getPathname());
        }
    }
    foreach (File::directories($this->pdfDir) as $dir) {
        if (! in_array($dir, $this->before_dirs, true)) {
            File::deleteDirectory($dir);
        }
    }
});

function expectPdf($response): void
{
    $response->assertOk();
    expect($response->headers->get('content-type'))->toContain('application/pdf');
    expect(str_starts_with($response->getContent(), '%PDF'))->toBeTrue();
}

test('untranslated section pdf without header or footer', function () {
    expectPdf($this->actingAs($this->user)->get(route('downloads.downloadUntranslatedPdf', $this->section->id)));
});

test('untranslated section pdf with header and footer additions', function () {
    Addition::create(['type' => 'header', 'content' => '<p>Header text</p>']);
    Addition::create(['type' => 'footer', 'content' => '<p>Footer text</p>']);

    expectPdf($this->actingAs($this->user)->get(route('downloads.downloadUntranslatedPdf', $this->section->id)));
});

test('untranslated section pdf paginates a long section', function () {
    QuestionFactory::new()->count(3)->create([
        'section_id' => $this->section->id,
        'content' => '<p>' . str_repeat('word ', 500) . '</p>',
    ]);

    expectPdf($this->actingAs($this->user)->get(route('downloads.downloadUntranslatedPdf', $this->section->id)));
});

test('untranslated section pdf for an empty section', function () {
    $empty = Section::factory()->create();

    expectPdf($this->actingAs($this->user)->get(route('downloads.downloadUntranslatedPdf', $empty->id)));
});

test('untranslated section pdf 404s for an unknown section', function () {
    $this->actingAs($this->user)->get('/downloads/untranslated/sections/9999')->assertNotFound();
});

test('translated section pdf without additions', function () {
    expectPdf($this->actingAs($this->user)
        ->get(route('downloads.downloadTranslatedPdf', [$this->translation->id, $this->section->id])));
});

test('translated section pdf with header and footer additions', function () {
    Addition::create(['type' => 'header', 'content' => '<p>Header text</p>']);
    Addition::create(['type' => 'footer', 'content' => '<p>Footer text</p>']);

    expectPdf($this->actingAs($this->user)
        ->get(route('downloads.downloadTranslatedPdf', [$this->translation->id, $this->section->id])));
});

test('translated section pdf paginates and handles a section with no translations', function () {
    QuestionTranslation::factory()->count(3)->create([
        'question_id' => $this->question->id,
        'translation_id' => $this->translation->id,
        'content' => '<p>' . str_repeat('mot ', 500) . '</p>',
    ]);
    expectPdf($this->actingAs($this->user)
        ->get(route('downloads.downloadTranslatedPdf', [$this->translation->id, $this->section->id])));

    $other = Section::factory()->create();
    expectPdf($this->actingAs($this->user)
        ->get(route('downloads.downloadTranslatedPdf', [$this->translation->id, $other->id])));
});

test('translated section pdf 404s for an unknown section', function () {
    $this->actingAs($this->user)->get('/downloads/translations/' . $this->translation->id . '/sections/9999')->assertNotFound();
});

test('question pdf is generated, stored and linked to the question', function () {
    $this->actingAs($this->host)->post(route('questions.generate-pdf', $this->question->id))
        ->assertRedirect(route('questions.editor', ['question' => $this->question]))
        ->assertSessionHas('success');

    $path = $this->question->fresh()->file_path;
    expect($path)->toBe('pdfs/questions/question_' . $this->question->id . '.pdf');
    expect(File::exists(public_path($path)))->toBeTrue();
    expect(str_starts_with(File::get(public_path($path)), '%PDF'))->toBeTrue();
});

test('question pdf 404s for an unknown question', function () {
    $this->actingAs($this->host)->post('/questions/generate-pdf/9999')->assertNotFound();
});

test('translation pdf is generated, stored and linked to the translation', function () {
    $this->actingAs($this->user)->post(route('translationPDF', $this->qt->id))
        ->assertRedirect(route('question-translation.editor', ['questionTranslation' => $this->qt]))
        ->assertSessionHas('success');

    $path = $this->qt->fresh()->file_path;
    expect($path)->toBe('pdfs/questions_translated/translation_' . $this->qt->id . '.pdf');
    expect(str_starts_with(\Illuminate\Support\Facades\Storage::disk('private_pdfs')->get($path), '%PDF'))->toBeTrue();
});

test('translation pdf 404s for an unknown translation', function () {
    $this->actingAs($this->user)->post('/translationPDF/9999')->assertNotFound();
});

test('guests cannot generate pdfs', function () {
    $this->get(route('downloads.downloadUntranslatedPdf', $this->section->id))->assertRedirect('/login');
});
