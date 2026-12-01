<?php

use App\Models\AuditEvent;
use App\Models\Delegation;
use App\Models\Question;
use App\Models\Section;
use App\Models\Translation;
use App\Models\User;
use App\Support\Results\ResultsBoard;
use App\Support\RichText;
use Database\Factories\QuestionFactory;

function authoringFixtures(): array
{
    config(['olym.demo.leader_authoring' => true]);
    $usa = Delegation::factory()->create(['name' => 'USA']);
    $gbr = Delegation::factory()->create(['name' => 'GBR']);
    $leader = User::factory()->withoutRole()->create();
    $leader->grantRole('leader', $usa);
    $other = User::factory()->withoutRole()->create();
    $other->grantRole('leader', $gbr);
    $host = User::factory()->withoutRole()->create();
    $host->grantRole('host');
    $official = Section::create(['title' => 'Official', 'description' => 'Host exam']);
    $officialQ = Question::create(['section_id' => $official->id, 'title' => 'Official Q']);

    return compact('usa', 'gbr', 'leader', 'other', 'host', 'official', 'officialQ');
}

it('lets a leader write a section and questions for their own delegation, with audit events', function () {
    $fx = authoringFixtures();

    $this->actingAs($fx['leader'])->get(route('create'))->assertOk();
    $this->actingAs($fx['leader'])->post(route('sections.store'), ['title' => 'Our practice', 'description' => 'Warm-up'])->assertRedirect();
    $section = Section::where('title', 'Our practice')->firstOrFail();
    expect($section->owner_delegation_id)->toBe($fx['usa']->id);

    $this->actingAs($fx['leader'])->post(route('questions.store'), ['title' => 'Q1', 'description' => 'd', 'max_marks' => 5, 'section_id' => $section->id])->assertRedirect();
    $question = Question::where('title', 'Q1')->firstOrFail();
    $this->actingAs($fx['leader'])->put(route('questions.updateTitle', $question), ['title' => 'Q1 renamed', 'max_marks' => 5])->assertRedirect();
    $this->actingAs($fx['leader'])->post(route('questions.save-content', $question->id), ['content' => '<p>x</p>'])->assertRedirect();
    $this->actingAs($fx['leader'])->put(route('sections.update', $section), ['title' => 'Our practice 2', 'description' => 'W'])->assertRedirect();
    $this->actingAs($fx['leader'])->get(route('sections.show', $section))->assertOk()->assertSee('Save section');
    $this->actingAs($fx['leader'])->delete(route('questions.destroy', $question))->assertRedirect();

    expect(AuditEvent::pluck('action')->all())->toContain('section.create', 'question.create', 'question.update', 'section.update', 'question.delete');
});

it('refuses a leader on official sections and on another delegation\'s section', function () {
    $fx = authoringFixtures();
    $gbrSection = Section::create(['title' => 'GBR private', 'description' => 'x', 'owner_delegation_id' => $fx['gbr']->id]);
    $gbrQ = Question::create(['section_id' => $gbrSection->id, 'title' => 'GBR Q']);

    $this->actingAs($fx['leader'])->post(route('questions.store'), ['title' => 'Q', 'description' => 'd', 'section_id' => $fx['official']->id])->assertForbidden();
    $this->actingAs($fx['leader'])->put(route('questions.updateTitle', $fx['officialQ']), ['title' => 'hijack', 'max_marks' => 5])->assertForbidden();
    $this->actingAs($fx['leader'])->put(route('sections.update', $fx['official']), ['title' => 'x', 'description' => 'y'])->assertForbidden();
    $this->actingAs($fx['leader'])->delete(route('sections.delete', $fx['official']))->assertForbidden();
    $this->actingAs($fx['leader'])->post(route('questions.generate-pdf', $fx['officialQ']->id))->assertForbidden();

    $this->actingAs($fx['leader'])->put(route('questions.updateTitle', $gbrQ), ['title' => 'hijack', 'max_marks' => 5])->assertNotFound();
    $this->actingAs($fx['leader'])->post(route('questions.store'), ['title' => 'Q', 'description' => 'd', 'section_id' => $gbrSection->id])->assertNotFound();
    expect($fx['officialQ']->fresh()->title)->toBe('Official Q')->and($gbrQ->fresh()->title)->toBe('GBR Q');
});

it('hides a delegation\'s own section from other delegations in every list and by URL', function () {
    $fx = authoringFixtures();
    $section = Section::create(['title' => 'USA secret practice', 'description' => 'x', 'owner_delegation_id' => $fx['usa']->id]);
    $question = Question::create(['section_id' => $section->id, 'title' => 'USA secret Q']);
    $gbrTranslation = Translation::create(['delegation_id' => $fx['gbr']->id, 'language' => 'English']);

    foreach ([route('dashboard'), route('sections.index'), route('downloads.sectionsUntranslated'), route('moderation.sections', $fx['gbr'])] as $url) {
        $this->actingAs($fx['other'])->get($url)->assertDontSee('USA secret practice');
    }
    foreach ([route('sections.show', $section), route('comments.questions', $section), route('comment.show', $question), route('questions.editor', $question),
        route('downloads.downloadUntranslatedPdf', $section->id), route('moderation.show', [$fx['gbr']->id, $section->id]),
        route('translations.questions', [$gbrTranslation->id, $section->id])] as $url) {
        $this->actingAs($fx['other'])->get($url)->assertNotFound();
    }

    $this->actingAs($fx['leader'])->get(route('dashboard'))->assertSee('USA secret practice');
    $this->actingAs($fx['host'])->get(route('dashboard'))->assertSee('USA secret practice');
    $this->actingAs($fx['host'])->get(route('sections.show', $section))->assertOk();
    $this->actingAs($fx['host'])->get(route('moderation.show', [$fx['gbr']->id, $section->id]))->assertNotFound();
    expect(collect(ResultsBoard::build($fx['host'])['sections'] ?? [])->pluck('title')->all())->not->toContain('USA secret practice');
});

it('lets the owner leader generate the PDF of their own question', function () {
    $fx = authoringFixtures();
    $section = Section::create(['title' => 'Own', 'description' => 'x', 'owner_delegation_id' => $fx['usa']->id]);
    $question = Question::create(['section_id' => $section->id, 'title' => 'Own Q', 'content' => '<p>hi</p>']);

    $this->actingAs($fx['leader'])->post(route('questions.generate-pdf', $question->id))->assertRedirect();
    $this->actingAs($fx['other'])->get('/pdfs/questions/question_'.$question->id.'.pdf')->assertNotFound();
    @unlink(public_path('pdfs/questions/question_'.$question->id.'.pdf'));
});

it('refuses every leader write when the demo flag is off, and the host keeps full control', function () {
    $fx = authoringFixtures();
    $own = Section::create(['title' => 'Own', 'description' => 'x', 'owner_delegation_id' => $fx['usa']->id]);
    config(['olym.demo.leader_authoring' => false]);

    $this->actingAs($fx['leader'])->get(route('create'))->assertForbidden();
    $this->actingAs($fx['leader'])->post(route('sections.store'), ['title' => 'T', 'description' => 'D'])->assertForbidden();
    $this->actingAs($fx['leader'])->post(route('questions.store'), ['title' => 'Q', 'description' => 'd', 'section_id' => $own->id])->assertForbidden();
    $this->actingAs($fx['leader'])->get(route('dashboard'))->assertDontSee('href="'.route('create').'"', false);

    $this->actingAs($fx['host'])->put(route('sections.update', $own), ['title' => 'Host edit', 'description' => 'D'])->assertRedirect();
    $this->actingAs($fx['host'])->post(route('sections.store'), ['title' => 'Official 2', 'description' => 'D'])->assertRedirect();
    expect($own->fresh()->title)->toBe('Host edit')->and(Section::where('title', 'Official 2')->value('owner_delegation_id'))->toBeNull();
});

it('shows the question editor read-only to a leader on a host question and editable on their own', function () {
    $fx = authoringFixtures();
    $own = Section::create(['title' => 'Own practice', 'description' => 'x', 'owner_delegation_id' => $fx['usa']->id]);
    $ownQ = Question::create(['section_id' => $own->id, 'title' => 'Own Q']);
    $fx['officialQ']->update(['content' => '<p>Official body</p>']);

    $this->actingAs($fx['leader'])->get(route('questions.editor', $fx['officialQ']))
        ->assertOk()->assertSee('Official body', false)
        ->assertDontSee('name="title"', false)->assertDontSee('id="editor"', false);
    $this->actingAs($fx['leader'])->get(route('questions.editor', $ownQ))
        ->assertOk()->assertSee('name="title"', false)->assertSee('id="editor"', false);
});

it('drops images whose src was removed and country names follow the locale', function () {
    expect(RichText::clean('<p>a</p><img src="https://evil.test/x.png" alt="x"><img src="/storage/uploads/a.png">'))
        ->not->toContain('evil')->toContain('/storage/uploads/a.png')->and(substr_count(RichText::clean('<img src="http://e.test/a"><img>'), '<img'))->toBe(0);

    if (! class_exists(Locale::class)) {
        $this->markTestSkipped('intl missing');
    }
    $d = Delegation::factory()->create(['name' => 'Germany', 'country_code' => 'DE', 'code' => 'DE-1']);
    app()->setLocale('fr');
    expect($d->label)->toBe('Allemagne (DE-1)');
    $none = Delegation::factory()->create(['name' => 'Plain', 'country_code' => 'ZZZ', 'code' => 'P-1']);
    expect($none->label)->toBe('Plain (P-1)');
});

it('requires a positive half-step max mark of at most 1000 on question create and edit', function () {
    $fx = authoringFixtures();
    $own = Section::create(['title' => 'Own', 'description' => 'x', 'owner_delegation_id' => $fx['usa']->id]);
    $base = ['title' => 'Q', 'description' => 'd', 'section_id' => $own->id];

    foreach ([null, '', 0, -1, 1000.5, 2.3, 'abc'] as $bad) {
        $this->actingAs($fx['leader'])->post(route('questions.store'), $base + ['max_marks' => $bad])->assertSessionHasErrors('max_marks');
    }
    $this->actingAs($fx['leader'])->post(route('questions.store'), $base)->assertSessionHasErrors('max_marks');
    expect(Question::where('section_id', $own->id)->count())->toBe(0);
    $this->actingAs($fx['leader'])->post(route('questions.store'), $base + ['max_marks' => 1000])->assertSessionHasNoErrors();
    $question = Question::where('section_id', $own->id)->firstOrFail();
    expect($question->max_marks)->toBe(1000.0);

    $this->actingAs($fx['leader'])->put(route('questions.updateTitle', $question), ['title' => 'Q'])->assertSessionHasErrors('max_marks');
    $this->actingAs($fx['leader'])->put(route('questions.updateTitle', $question), ['title' => 'Q', 'max_marks' => 0])->assertSessionHasErrors('max_marks');
    $this->actingAs($fx['leader'])->put(route('questions.updateTitle', $question), ['title' => 'Q', 'max_marks' => 2.5])->assertSessionHasNoErrors();
    expect($question->fresh()->max_marks)->toBe(2.5);
});

it('generates a section PDF for the owning leader only while authoring is on, never for another delegation', function () {
    $fx = authoringFixtures();
    $own = Section::create(['title' => 'Own', 'description' => 'x', 'owner_delegation_id' => $fx['usa']->id]);
    $question = QuestionFactory::new()->create(['section_id' => $own->id]);
    $file = public_path('pdfs/questions/question_'.$question->id.'.pdf');

    $this->actingAs($fx['leader'])->post(route('questions.generate-pdf', $question->id))->assertRedirect();
    expect(file_exists($file))->toBeTrue();
    @unlink($file);
    $this->actingAs($fx['other'])->post(route('questions.generate-pdf', $question->id))->assertNotFound();
    $this->actingAs($fx['host'])->post(route('questions.generate-pdf', $question->id))->assertRedirect();
    @unlink($file);

    config(['olym.demo.leader_authoring' => false]);
    $this->actingAs($fx['leader'])->post(route('questions.generate-pdf', $question->id))->assertForbidden();
    $this->actingAs($fx['leader'])->post(route('header.generate-pdf'))->assertForbidden();
    $this->actingAs($fx['leader'])->post(route('footer.generate-pdf'))->assertForbidden();
});
