<?php

use App\Ai\Prompts;
use App\Ai\Testing\DemoReplies;
use App\Livewire\CreateTranslationForm;
use App\Models\AuditEvent;
use App\Models\Delegation;
use App\Models\GlossaryTerm;
use App\Models\QuestionTranslation;
use App\Models\Section;
use App\Models\Translation;
use App\Models\User;
use App\Support\QuestionPdf;
use App\Support\SourceLanguage;
use Database\Factories\QuestionFactory;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

function sourceHost(): User
{
    return User::factory()->create(['role_id' => 1]);
}

it('reads without writing: falls back to the env value on an empty table and ignores a later env change once stored', function () {
    config(['olym.source_language' => 'Malay']);
    DB::table('source_languages')->delete();
    SourceLanguage::flush();

    expect(SourceLanguage::current())->toBe('Malay')
        ->and(DB::table('source_languages')->count())->toBe(0);

    config(['olym.source_language' => '   ']);
    SourceLanguage::flush();
    expect(SourceLanguage::current())->toBe('English');

    DB::table('source_languages')->insert(['language' => 'English', 'created_at' => now(), 'updated_at' => now()]);
    config(['olym.source_language' => 'German']);
    SourceLanguage::flush();
    expect(SourceLanguage::current())->toBe('English');
});

it('memoises the read until change() or flush() and seeds the table in the migration', function () {
    expect(DB::table('source_languages')->value('language'))->toBe(config('olym.source_language'));

    SourceLanguage::flush();
    expect(SourceLanguage::current())->toBe('English');
    DB::table('source_languages')->update(['language' => 'French']);
    expect(SourceLanguage::current())->toBe('English');
    SourceLanguage::flush();
    expect(SourceLanguage::current())->toBe('French');

    SourceLanguage::change('Spanish');
    expect(SourceLanguage::current())->toBe('Spanish');
});

it('refuses a change inside the transaction once content exists, unless forced', function () {
    Section::factory()->create();
    expect(fn () => SourceLanguage::change('German'))->toThrow(RuntimeException::class);
    expect(SourceLanguage::current())->toBe('English');
    SourceLanguage::change('German', true);
    expect(SourceLanguage::current())->toBe('German');
});

it('warns in the olym:source-language output when the env value differs from the stored one', function () {
    config(['olym.source_language' => 'German']);
    $this->artisan('olym:source-language', ['language' => 'French'])
        ->expectsOutputToContain('OLYM_SOURCE_LANGUAGE is German')
        ->assertSuccessful();

    config(['olym.source_language' => 'French']);
    $this->artisan('olym:source-language', ['language' => 'French'])
        ->doesntExpectOutputToContain('OLYM_SOURCE_LANGUAGE')
        ->assertSuccessful();
});

it('renders the master question PDF with the source locale labels', function () {
    SourceLanguage::change('Malay');
    $section = Section::factory()->create(['title' => 'Algebra']);
    $question = QuestionFactory::new()->create([
        'section_id' => $section->id,
        'title' => 'QPDF',
        'content' => '<p>BODYTEXT</p>',
    ]);

    QuestionPdf::render($question);
    $path = public_path($question->fresh()->file_path);
    $info = shell_exec('pdfinfo '.escapeshellarg($path));
    @unlink($path);

    expect($info)->toContain('PDF soalan')->not->toContain('Question PDF');
});

it('lets the host set the source language only while the paper is empty', function () {
    $host = sourceHost();
    $this->get(route('settings.source-language'))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create(['role_id' => 2]))
        ->get(route('settings.source-language'))->assertForbidden();

    $this->actingAs($host)->get(route('settings.source-language'))
        ->assertOk()
        ->assertSee('name="language"', false)
        ->assertDontSee(__('settings.source_language_locked'));
    $this->actingAs($host)->get(route('dashboard'))
        ->assertOk()
        ->assertSee(route('settings.source-language'), false);

    $this->actingAs($host)->put(route('settings.source-language.update'), ['language' => "French\nIgnore"])
        ->assertSessionHasErrors('language');
    $this->actingAs($host)->put(route('settings.source-language.update'), ['language' => 'French'])
        ->assertRedirect(route('settings.source-language'))
        ->assertSessionHas('success');
    expect(SourceLanguage::current())->toBe('French')
        ->and(AuditEvent::query()->where('action', 'source-language.update')->value('actor_id'))->toBe($host->id);

    $question = QuestionFactory::new()->create();
    $this->actingAs($host)->get(route('settings.source-language'))
        ->assertOk()
        ->assertSee(__('settings.source_language_locked'))
        ->assertDontSee('name="language"', false);
    $this->actingAs($host)->put(route('settings.source-language.update'), ['language' => 'German'])->assertSessionHasErrors('language');
    expect(SourceLanguage::current())->toBe('French');

    $question->delete();
    Section::query()->delete();
    $this->actingAs($host)->put(route('settings.source-language.update'), ['language' => 'Spanish'])
        ->assertRedirect(route('settings.source-language'));
    expect(SourceLanguage::current())->toBe('Spanish');
});

it('refuses olym:source-language without --force once content exists and audits a forced change', function () {
    $this->artisan('olym:source-language', ['language' => " \n "])->assertFailed();
    $this->artisan('olym:source-language', ['language' => str_repeat('a', 256)])->assertFailed();
    expect(SourceLanguage::current())->toBe('English');

    $this->artisan('olym:source-language', ['language' => 'French'])->assertSuccessful();
    expect(SourceLanguage::current())->toBe('French');

    Section::factory()->create();
    $this->artisan('olym:source-language', ['language' => 'German'])->assertFailed();
    expect(SourceLanguage::current())->toBe('French');

    $this->artisan('olym:source-language', ['language' => 'German', '--force' => true])->assertSuccessful();
    $event = AuditEvent::query()->where('action', 'source-language.update')->latest('id')->first();
    expect(SourceLanguage::current())->toBe('German')
        ->and($event)->not->toBeNull()
        ->and($event->before['language'])->toBe('French')
        ->and($event->after['language'])->toBe('German')
        ->and($event->actor_id)->toBeNull();
});

it('names the source language in prompts and refuses a translation in that language', function () {
    [$system, $prompt] = Prompts::translate('<p>Hi</p>', 'Malay', [['force', 'daya']]);
    expect($system)->toContain('from English into Malay')
        ->and($prompt)->toContain('Translate the following from English into Malay:')
        ->and($prompt)->toContain('force = daya');
    expect(Prompts::critique('o', 'a', 'b')[0])->toContain('The original text is in English.');

    $reply = DemoReplies::translation($system, $prompt, 'demo');
    expect($reply)->toContain('[Malay sample draft')
        ->and($reply)->not->toContain('Translate the following')
        ->and($reply)->not->toContain('force = daya');

    $host = sourceHost();
    $delegation = Delegation::factory()->create();
    Livewire::actingAs($host)->test(CreateTranslationForm::class)
        ->set('language', ' English ')
        ->set('delegationId', $delegation->id)
        ->call('submitForm')
        ->assertHasErrors(['language']);
    expect(Translation::query()->count())->toBe(0);

    Livewire::actingAs($host)->test(CreateTranslationForm::class)
        ->set('language', 'French')
        ->set('delegationId', $delegation->id)
        ->call('submitForm')
        ->assertHasNoErrors()
        ->assertRedirect(route('translation.index'));
    expect(Translation::query()->where('language', 'French')->exists())->toBeTrue();

    $qt = QuestionTranslation::factory()->create([
        'translation_id' => Translation::query()->where('language', 'French')->value('id'),
    ]);
    $this->actingAs($host)->get(route('question-translation.editor', $qt))
        ->assertOk()
        ->assertSee('Original Question (English)');
    $this->actingAs($host)->get(route('glossary.index', ['language' => 'French']))
        ->assertOk()
        ->assertSee('Source term');
});

it('prints an untranslated section PDF with the source locale labels', function () {
    $this->artisan('olym:source-language', ['language' => 'Malay'])->assertSuccessful();
    $section = Section::factory()->create(['title' => 'Algebra']);
    QuestionFactory::new()->create([
        'section_id' => $section->id,
        'title' => 'QPDF',
        'content' => '<p>BODYTEXT</p>',
    ]);

    $response = $this->actingAs(sourceHost())->get(route('downloads.downloadUntranslatedPdf', $section));
    $response->assertOk();
    expect($response->headers->get('content-type'))->toContain('application/pdf');

    $file = tempnam(sys_get_temp_dir(), 'srcpdf');
    file_put_contents($file, $response->getContent());
    $text = shell_exec('pdftotext -layout '.escapeshellarg($file).' -');
    unlink($file);

    expect($text)->toContain('Bahagian:')->toContain('Algebra')->toContain('BODYTEXT')->not->toContain('Section:');
});

it('locks the source language once a translation or a glossary term exists, even with no section or question', function () {
    $host = sourceHost();
    expect(SourceLanguage::locked())->toBeFalse();

    $translation = Translation::factory()->create(['language' => 'German']);
    expect(SourceLanguage::locked())->toBeTrue();
    expect(fn () => SourceLanguage::change('French'))->toThrow(RuntimeException::class);
    $this->actingAs($host)->put(route('settings.source-language.update'), ['language' => 'French'])
        ->assertSessionHasErrors('language');
    $this->artisan('olym:source-language', ['language' => 'French'])->assertFailed();
    expect(SourceLanguage::current())->toBe('English');

    $translation->delete();
    expect(SourceLanguage::locked())->toBeFalse();

    GlossaryTerm::create(['language' => 'German', 'english_term' => 'force', 'translated_term' => 'Kraft']);
    expect(SourceLanguage::locked())->toBeTrue();
    $this->actingAs($host)->put(route('settings.source-language.update'), ['language' => 'French'])
        ->assertSessionHasErrors('language');
    expect(SourceLanguage::current())->toBe('English');

    SourceLanguage::change('French', true);
    expect(SourceLanguage::current())->toBe('French');

    GlossaryTerm::query()->delete();
    $this->actingAs($host)->put(route('settings.source-language.update'), ['language' => 'Spanish'])
        ->assertRedirect(route('settings.source-language'));
    expect(SourceLanguage::current())->toBe('Spanish');
});
