<?php

use App\Ai\Contracts\AiClient;
use App\Ai\Testing\FakeAiClient;
use App\Enums\Role;
use App\Livewire\TranslationCompare;
use App\Models\AiFeatureModel;
use App\Models\AuditEvent;
use App\Models\Delegation;
use App\Models\GlossaryTerm;
use App\Models\QuestionTranslation;
use App\Models\Translation;
use App\Models\User;
use Database\Factories\QuestionFactory;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;

function glossaryPeople(string $language = 'French'): array
{
    $delegation = Delegation::factory()->create();
    $translation = Translation::factory()->create(['delegation_id' => $delegation->id, 'language' => $language]);
    $translator = User::factory()->withoutRole()->create();
    $translator->grantRole('translator', $delegation);
    $reader = User::factory()->withoutRole()->create();
    $reader->grantRole('read-only', $delegation);

    return [$delegation, $translator, $reader, $translation];
}

function glossaryTerm(string $english, string $translated, string $language = 'French', ?int $delegationId = null, ?string $note = null): GlossaryTerm
{
    return GlossaryTerm::create([
        'language' => $language,
        'english_term' => $english,
        'translated_term' => $translated,
        'note' => $note,
        'delegation_id' => $delegationId,
    ]);
}

test('a host or admin writes site-wide terms and a translator writes only their delegation', function () {
    [$delegation, $translator, $reader] = glossaryPeople();
    $other = Delegation::factory()->create();
    Translation::factory()->create(['delegation_id' => $other->id, 'language' => 'French']);
    $host = User::factory()->create(['role_id' => Role::Host->value]);
    $admin = User::factory()->create(['role_id' => Role::Admin->value]);

    $this->actingAs($host)->post(route('glossary.site.store'), [
        'language' => 'French', 'english_term' => 'force', 'translated_term' => 'SITEFORCE', 'note' => 'shared',
    ])->assertRedirect(route('glossary.index', ['language' => 'French']));
    $site = GlossaryTerm::whereNull('delegation_id')->where('english_term', 'force')->first();
    expect($site)->not->toBeNull()->and($site->note)->toBe('shared');

    $this->actingAs($admin)->put(route('glossary.site.update', $site), [
        'language' => 'French', 'english_term' => 'Force', 'translated_term' => 'SITEFORCE2',
    ])->assertRedirect();
    expect($site->fresh()->translated_term)->toBe('SITEFORCE2')->and($site->fresh()->english_norm)->toBe('force');

    $this->actingAs($host)->from(route('glossary.index', ['language' => 'French']))
        ->post(route('glossary.site.store'), ['language' => 'French', 'english_term' => ' force ', 'translated_term' => 'again'])
        ->assertSessionHasErrors('english_term');
    expect(GlossaryTerm::whereNull('delegation_id')->where('english_norm', 'force')->count())->toBe(1);

    $this->actingAs($translator)->post(route('glossary.site.store'), [
        'language' => 'French', 'english_term' => 'mass', 'translated_term' => 'masse',
    ])->assertForbidden();
    $this->actingAs($translator)->put(route('glossary.site.update', $site), [
        'language' => 'French', 'english_term' => 'force', 'translated_term' => 'nope',
    ])->assertForbidden();
    $this->actingAs($translator)->delete(route('glossary.site.destroy', $site))->assertForbidden();
    $this->actingAs($translator)->post(route('glossary.site.import'), ['language' => 'French'])->assertForbidden();

    $this->actingAs($translator)->post(route('glossary.store', $delegation), [
        'language' => 'French', 'english_term' => 'mass', 'translated_term' => 'masse',
    ])->assertRedirect();
    $own = GlossaryTerm::where('delegation_id', $delegation->id)->where('english_term', 'mass')->first();
    expect($own)->not->toBeNull();

    $this->actingAs($translator)->put(route('glossary.update', [$delegation, $own]), [
        'language' => 'French', 'english_term' => 'mass', 'translated_term' => 'masse2', 'note' => 'ours',
    ])->assertRedirect();
    expect($own->fresh()->translated_term)->toBe('masse2');

    $this->actingAs($translator)->post(route('glossary.store', $other), [
        'language' => 'French', 'english_term' => 'mass', 'translated_term' => 'stolen',
    ])->assertForbidden();
    $this->actingAs($translator)->put(route('glossary.update', [$delegation, $site]), [
        'language' => 'French', 'english_term' => 'force', 'translated_term' => 'stolen',
    ])->assertNotFound();
    $this->actingAs($translator)->put(route('glossary.update', [$other, $own]), [
        'language' => 'French', 'english_term' => 'mass', 'translated_term' => 'stolen',
    ])->assertForbidden();

    $foreign = glossaryTerm('velocity', 'OTHERSECRET', 'French', $other->id);
    $this->actingAs($translator)->get(route('glossary.index', ['language' => 'French']))
        ->assertOk()
        ->assertSee('SITEFORCE2')
        ->assertSee('masse2')
        ->assertDontSee('OTHERSECRET')
        ->assertDontSee(route('glossary.site.store'), false)
        ->assertSee(route('glossary.store', $delegation), false);
    $this->actingAs($reader)->get(route('glossary.index', ['language' => 'French']))
        ->assertOk()
        ->assertSee('SITEFORCE2')
        ->assertSee('masse2')
        ->assertDontSee('OTHERSECRET')
        ->assertDontSee('name="english_term"', false)
        ->assertDontSee('type="file"', false);
    $this->actingAs($reader)->post(route('glossary.store', $delegation), [
        'language' => 'French', 'english_term' => 'mass', 'translated_term' => 'nope',
    ])->assertForbidden();
    $this->actingAs($reader)->delete(route('glossary.destroy', [$delegation, $own]))->assertForbidden();
    $this->actingAs($host)->get(route('glossary.index', ['language' => 'French']))->assertOk()->assertSee('OTHERSECRET');

    $this->actingAs($translator)->get(route('translation.index'))->assertOk()->assertSee(route('glossary.index'), false);
    $this->actingAs($translator)->from(route('glossary.index', ['language' => 'French']))
        ->post(route('glossary.store', $delegation), ['language' => 'French', 'english_term' => '   ', 'translated_term' => 'x'])
        ->assertSessionHasErrors('english_term');

    $this->actingAs($translator)->delete(route('glossary.destroy', [$delegation, $own]))->assertRedirect();
    expect(GlossaryTerm::find($own->id))->toBeNull();
    $this->actingAs($host)->delete(route('glossary.site.destroy', $site))->assertRedirect();
    expect(GlossaryTerm::find($site->id))->toBeNull()->and(GlossaryTerm::find($foreign->id))->not->toBeNull();
});

test('one site-wide row survives a case variant and a deleted delegation takes its private terms with it', function () {
    [$delegation] = glossaryPeople();
    $siteForce = glossaryTerm('Force', 'force', 'French', null);
    expect($siteForce->delegation_scope)->toBe(0);
    expect(fn () => glossaryTerm('force', 'autre', 'French', null))->toThrow(QueryException::class);

    $owned = glossaryTerm('mass', 'masse', 'French', $delegation->id);
    expect($owned->delegation_scope)->toBe($delegation->id);
    $siteMass = glossaryTerm('mass', 'site', 'French', null);
    $delegation->delete();

    expect(GlossaryTerm::find($owned->id))->toBeNull()
        ->and($siteMass->fresh())->not->toBeNull()
        ->and($siteMass->fresh()->delegation_id)->toBeNull()
        ->and(GlossaryTerm::find($siteForce->id))->not->toBeNull();
    expect(fn () => glossaryTerm('mass', 'autre', 'French', null))->toThrow(QueryException::class);
});

test('the editor lists terms that occur and lets the delegation override the site-wide term', function () {
    [$delegation, $translator, , $translation] = glossaryPeople();
    glossaryTerm('force', 'SITEFORCE', 'French', null);
    glossaryTerm('Force', 'DELFORCE', 'French', $delegation->id);
    glossaryTerm('velocity', 'VELABSENT', 'French', null);
    glossaryTerm('Energy', 'ENERGYSHOW', 'French', null);

    $question = QuestionFactory::new()->create([
        'title' => 'Energy',
        'content' => '<p>The force is forceful.</p>',
    ]);
    $qt = QuestionTranslation::factory()->create([
        'question_id' => $question->id,
        'translation_id' => $translation->id,
        'content' => '<p>brouillon</p>',
    ]);

    $this->actingAs($translator)->get(route('question-translation.editor', $qt))
        ->assertOk()
        ->assertSee('DELFORCE')
        ->assertSee('ENERGYSHOW')
        ->assertDontSee('SITEFORCE')
        ->assertDontSee('VELABSENT');
});

test('a script in a glossary term is escaped in the editor', function () {
    [$delegation, $translator, , $translation] = glossaryPeople();
    glossaryTerm('<script>alert(1)</script>', '<img src=x onerror=alert(1)>', 'French', null);
    $question = QuestionFactory::new()->create([
        'title' => 'Harmless title',
        'content' => '<p>Symbol &lt;script&gt;alert(1)&lt;/script&gt; appears.</p>',
    ]);
    $qt = QuestionTranslation::factory()->create([
        'question_id' => $question->id,
        'translation_id' => $translation->id,
        'content' => '<p>brouillon</p>',
    ]);

    $this->actingAs($translator)->get(route('question-translation.editor', $qt))
        ->assertOk()
        ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
        ->assertSee('&lt;img src=x onerror=alert(1)&gt;', false)
        ->assertDontSee('<script>alert(1)</script>', false)
        ->assertDontSee('<img src=x onerror=alert(1)>', false);
});

test('the AI prompt contains only glossary pairs that occur in the source', function () {
    [$delegation, $translator, , $translation] = glossaryPeople();
    glossaryTerm('force', 'SITEFORCE', 'French', null, 'CHATTYNOTE');
    glossaryTerm('force', 'DELFORCE', 'French', $delegation->id, 'ALSONOTE');
    glossaryTerm('velocity', 'VITESSEABSENT', 'French', null);
    glossaryTerm('momentum', 'TITLEONLY', 'French', null);
    glossaryTerm('energy', 'ENERGIESHOW', 'French', null);

    $question = QuestionFactory::new()->create([
        'title' => 'momentum',
        'content' => '<p>A forceful push. The force adds energy.</p>',
    ]);
    $qt = QuestionTranslation::factory()->create([
        'question_id' => $question->id,
        'translation_id' => $translation->id,
        'content' => '<p>brouillon</p>',
    ]);
    $fake = new FakeAiClient(['translation' => 'ok', 'critique' => 'ok']);
    $this->app->instance(AiClient::class, $fake);

    $this->actingAs($translator)->post(route('AItranslation', $qt->id))->assertOk();
    $prompt = $fake->calls[0]['prompt'];
    expect($prompt)->toContain('Use these translations for these terms:')
        ->and($prompt)->toContain('force = DELFORCE')
        ->and($prompt)->toContain('energy = ENERGIESHOW')
        ->and($prompt)->not->toContain('SITEFORCE')
        ->and($prompt)->not->toContain('CHATTYNOTE')
        ->and($prompt)->not->toContain('ALSONOTE')
        ->and($prompt)->not->toContain('VITESSEABSENT')
        ->and($prompt)->not->toContain('TITLEONLY')
        ->and($prompt)->not->toContain('force = SITEFORCE');
});

test('the forty-first longest glossary term is left out of the prompt', function () {
    [$delegation, $translator, , $translation] = glossaryPeople();
    $words = [];
    for ($i = 1; $i <= 41; $i++) {
        $english = 't'.str_repeat('x', $i);
        $words[] = $english;
        glossaryTerm($english, 'TR'.$i.'UNIQUE', 'French', null);
    }
    $question = QuestionFactory::new()->create(['title' => 'Plain', 'content' => '<p>'.implode(' ', $words).'</p>']);
    $qt = QuestionTranslation::factory()->create([
        'question_id' => $question->id,
        'translation_id' => $translation->id,
        'content' => '<p>brouillon</p>',
    ]);
    $fake = new FakeAiClient(['translation' => 'ok', 'critique' => 'ok']);
    $this->app->instance(AiClient::class, $fake);

    $this->actingAs($translator)->post(route('AItranslation', $qt->id))->assertOk();
    $prompt = $fake->calls[0]['prompt'];
    expect(GlossaryTerm::PROMPT_CAP)->toBe(40)
        ->and($prompt)->toContain('TR41UNIQUE')
        ->and($prompt)->toContain('TR2UNIQUE')
        ->and($prompt)->not->toContain('TR1UNIQUE');
});

test('model compare sends the same glossary pairs', function () {
    config(['ai.features.translation.provider' => 'openai', 'prism.providers.openai.api_key' => 'k']);
    AiFeatureModel::create(['feature' => 'translation', 'provider' => 'openai', 'model' => 'gpt-4o-mini', 'is_default' => true]);
    AiFeatureModel::create(['feature' => 'translation', 'provider' => 'openai', 'model' => 'gpt-4o', 'is_default' => false]);

    [$delegation, $translator, , $translation] = glossaryPeople();
    glossaryTerm('energy', 'ENERGIEPROMPT', 'French', null, 'CHATTYNOTE');
    $question = QuestionFactory::new()->create(['title' => 'Plain', 'content' => '<p>The energy is conserved.</p>']);
    $qt = QuestionTranslation::factory()->create([
        'question_id' => $question->id,
        'translation_id' => $translation->id,
        'content' => '<p>brouillon</p>',
    ]);
    $fake = new FakeAiClient(['translation' => 'bonjour']);
    $this->app->instance(AiClient::class, $fake);

    $component = Livewire::actingAs($translator)->test(TranslationCompare::class, ['questionTranslationId' => $qt->id])
        ->set('selected', ['openai|gpt-4o-mini', 'openai|gpt-4o'])
        ->call('start');
    expect($component->get('notice'))->toBeNull();
    $component->call('step');

    expect($fake->calls)->not->toBeEmpty()
        ->and($fake->calls[0]['prompt'])->toContain('energy = ENERGIEPROMPT')
        ->and($fake->calls[0]['prompt'])->not->toContain('CHATTYNOTE');
});

test('csv import keeps quotes and a leading equals sign as text and rejects an over-cap file', function () {
    [$delegation, $translator] = glossaryPeople();
    $csv = "english_term,translated_term,note\n"
        ."\"force, net\",\"=1+1\",\"she said \"\"hi\"\"\"\n"
        ."\"=HYPERLINK(\"\"http://evil.test\"\")\",daya,leave\n";
    $file = UploadedFile::fake()->createWithContent('terms.csv', $csv);

    $this->actingAs($translator)->post(route('glossary.import', $delegation), [
        'language' => 'French',
        'file' => $file,
    ])->assertRedirect();

    $quoted = GlossaryTerm::where('delegation_id', $delegation->id)->where('english_term', 'force, net')->first();
    $formula = GlossaryTerm::where('delegation_id', $delegation->id)->where('translated_term', 'daya')->first();
    expect($quoted)->not->toBeNull()
        ->and($quoted->translated_term)->toBe('=1+1')
        ->and($quoted->note)->toBe('she said "hi"')
        ->and($formula)->not->toBeNull()
        ->and($formula->english_term)->toBe('=HYPERLINK("http://evil.test")');

    $exported = $this->actingAs($translator)->get(route('glossary.export', ['language' => 'French']))->assertOk()->getContent();
    expect($exported)->toStartWith("\xEF\xBB\xBF")->and($exported)->toContain("'=1+1")->and($exported)->toContain("'=HYPERLINK");

    $this->actingAs($translator)->post(route('glossary.import', $delegation), [
        'language' => 'French',
        'file' => UploadedFile::fake()->createWithContent('round.csv', $exported),
    ])->assertRedirect();
    expect(GlossaryTerm::where('delegation_id', $delegation->id)->where('english_term', 'force, net')->count())->toBe(1)
        ->and(GlossaryTerm::where('delegation_id', $delegation->id)->where('english_term', 'force, net')->first()->translated_term)->toBe('=1+1')
        ->and(GlossaryTerm::where('delegation_id', $delegation->id)->where('translated_term', 'daya')->count())->toBe(1)
        ->and(GlossaryTerm::where('delegation_id', $delegation->id)->where('translated_term', 'daya')->first()->english_term)->toBe('=HYPERLINK("http://evil.test")');

    $tooMany = ['english_term,translated_term,note'];
    for ($i = 1; $i <= 201; $i++) {
        $tooMany[] = "term{$i},tr{$i},";
    }
    $this->actingAs($translator)->from(route('glossary.index', ['language' => 'French']))
        ->post(route('glossary.import', $delegation), [
            'language' => 'French',
            'file' => UploadedFile::fake()->createWithContent('many.csv', implode("\n", $tooMany)."\n"),
        ])->assertSessionHasErrors('file');
    expect(GlossaryTerm::where('english_term', 'term1')->exists())->toBeFalse();

    $empty = "english_term,translated_term,note\nforce,daya,ok\n,missing,\n";
    $this->actingAs($translator)->from(route('glossary.index', ['language' => 'French']))
        ->post(route('glossary.import', $delegation), [
            'language' => 'French',
            'file' => UploadedFile::fake()->createWithContent('empty.csv', $empty),
        ])->assertSessionHasErrors('file');
    expect(GlossaryTerm::where('english_term', 'force')->where('translated_term', 'daya')->exists())->toBeFalse();

    $this->actingAs($translator)->from(route('glossary.index', ['language' => 'French']))
        ->post(route('glossary.import', $delegation), [
            'language' => 'French',
            'file' => UploadedFile::fake()->createWithContent('big.csv', str_repeat('a', GlossaryTerm::PROMPT_CAP).str_repeat('b', 256 * 1024)),
        ])->assertSessionHasErrors('file');
});

test('a language the user cannot translate is refused on store, import, export and update', function () {
    [$delegation, $translator] = glossaryPeople();
    $other = Delegation::factory()->create();
    Translation::factory()->create(['delegation_id' => $other->id, 'language' => 'German']);
    $csv = "english_term,translated_term,note\nmass,masse,\n";

    $this->actingAs($translator)->post(route('glossary.store', $delegation), [
        'language' => 'German', 'english_term' => 'mass', 'translated_term' => 'masse',
    ])->assertNotFound();
    expect(GlossaryTerm::where('english_term', 'mass')->exists())->toBeFalse();

    $this->actingAs($translator)->post(route('glossary.import', $delegation), [
        'language' => 'German',
        'file' => UploadedFile::fake()->createWithContent('german.csv', $csv),
    ])->assertNotFound();
    expect(GlossaryTerm::where('english_term', 'mass')->exists())->toBeFalse();

    $this->actingAs($translator)->get(route('glossary.export', ['language' => 'German']))->assertNotFound();

    $owned = glossaryTerm('mass', 'masse', 'French', $delegation->id);
    $this->actingAs($translator)->put(route('glossary.update', [$delegation, $owned]), [
        'language' => 'German', 'english_term' => 'mass', 'translated_term' => 'changed',
    ])->assertNotFound();
    expect($owned->fresh()->translated_term)->toBe('masse');

    $hidden = glossaryTerm('energy', 'energie', 'German', $delegation->id);
    $this->actingAs($translator)->put(route('glossary.update', [$delegation, $hidden]), [
        'language' => 'German', 'english_term' => 'energy', 'translated_term' => 'changed',
    ])->assertNotFound();
    expect($hidden->fresh()->translated_term)->toBe('energie');

    Translation::factory()->create(['delegation_id' => $delegation->id, 'language' => 'German']);
    $host = User::factory()->create(['role_id' => Role::Host->value]);
    $site = glossaryTerm('force', 'kraft', 'French', null);
    $this->actingAs($host)->put(route('glossary.site.update', $site), [
        'language' => 'German', 'english_term' => 'force', 'translated_term' => 'changed',
    ])->assertNotFound();
    expect($site->fresh()->translated_term)->toBe('kraft')->and($site->fresh()->language)->toBe('French');
});

test('glossary writes are audited', function () {
    [$delegation, $translator] = glossaryPeople();
    $host = User::factory()->create(['role_id' => Role::Host->value]);

    $this->actingAs($host)->post(route('glossary.site.store'), [
        'language' => 'French', 'english_term' => 'force', 'translated_term' => 'force', 'note' => 'shared',
    ])->assertRedirect();
    $site = GlossaryTerm::whereNull('delegation_id')->where('english_term', 'force')->first();
    $created = AuditEvent::where('action', 'glossary.create')->where('subject_id', (string) $site->id)->sole();
    expect($created->delegation_id)->toBeNull()
        ->and($created->actor_id)->toBe($host->id)
        ->and($created->after['english_term'])->toBe('force')
        ->and($created->after['note'])->toBe('shared');

    $this->actingAs($host)->put(route('glossary.site.update', $site), [
        'language' => 'French', 'english_term' => 'force', 'translated_term' => 'FORCE',
    ])->assertRedirect();
    $updated = AuditEvent::where('action', 'glossary.update')->where('subject_id', (string) $site->id)->sole();
    expect($updated->before['translated_term'])->toBe('force')->and($updated->after['translated_term'])->toBe('FORCE');

    $this->actingAs($translator)->post(route('glossary.import', $delegation), [
        'language' => 'French',
        'file' => UploadedFile::fake()->createWithContent('in.csv', "english_term,translated_term,note\nmass,masse,n1\nmass,masse2,n2\n"),
    ])->assertRedirect();
    $own = GlossaryTerm::where('delegation_id', $delegation->id)->where('english_norm', 'mass')->first();
    expect(AuditEvent::where('action', 'glossary.create')->where('subject_id', (string) $own->id)->where('delegation_id', $delegation->id)->count())->toBe(1)
        ->and(AuditEvent::where('action', 'glossary.update')->where('subject_id', (string) $own->id)->count())->toBe(1);

    $this->actingAs($host)->delete(route('glossary.site.destroy', $site))->assertRedirect();
    $deleted = AuditEvent::where('action', 'glossary.delete')->where('subject_id', (string) $site->id)->sole();
    expect($deleted->before['english_term'])->toBe('force')->and($deleted->after)->toBeNull();
});

test('the glossary list is paged and the fields are labelled', function () {
    [$delegation, $translator] = glossaryPeople();
    $host = User::factory()->create(['role_id' => Role::Host->value]);
    for ($i = 1; $i <= 101; $i++) {
        glossaryTerm(sprintf('term%03d', $i), 'tr'.$i, 'French', null);
    }

    $this->actingAs($translator)->get(route('glossary.index', ['language' => 'French']))
        ->assertOk()
        ->assertSee('term001')
        ->assertSee('term100')
        ->assertDontSee('term101');
    $this->actingAs($translator)->get(route('glossary.index', ['language' => 'French', 'page' => 2]))
        ->assertOk()
        ->assertSee('term101')
        ->assertDontSee('term001');
    $exported = $this->actingAs($translator)->get(route('glossary.export', ['language' => 'French']))->assertOk()->getContent();
    expect($exported)->toContain('term001')->and($exported)->toContain('term101');

    $html = $this->actingAs($host)->get(route('glossary.index', ['language' => 'French']))->assertOk()->getContent();
    $prefix = 'd'.$delegation->id;
    expect($html)->toContain('for="site-english"')
        ->and($html)->toContain('id="site-english"')
        ->and($html)->toContain('for="'.$prefix.'-english"')
        ->and($html)->toContain('id="'.$prefix.'-note"')
        ->and($html)->toContain('id="'.$prefix.'-file"')
        ->and($html)->toContain('aria-label="'.e(__('translation.glossary_import')).'"');
});
