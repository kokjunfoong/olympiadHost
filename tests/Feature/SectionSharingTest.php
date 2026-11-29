<?php

use App\Models\AuditEvent;
use App\Models\Delegation;
use App\Models\Question;
use App\Models\QuestionTranslation;
use App\Models\Section;
use App\Models\Translation;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

function sharingFixtures(): array
{
    config(['olym.demo.leader_authoring' => true]);
    $usa = Delegation::factory()->create(['name' => 'USA']);
    $gbr = Delegation::factory()->create(['name' => 'GBR']);
    $owner = User::factory()->withoutRole()->create();
    $owner->grantRole('leader', $usa);
    $rival = User::factory()->withoutRole()->create();
    $rival->grantRole('leader', $gbr);
    $host = User::factory()->withoutRole()->create();
    $host->grantRole('host');

    $section = Section::create(['title' => 'USA practice', 'description' => 'x', 'owner_delegation_id' => $usa->id]);
    $question = Question::create(['section_id' => $section->id, 'title' => 'USA Q', 'content' => '<p>q</p>']);
    $master = 'pdfs/questions/question_'.$question->id.'.pdf';
    @mkdir(dirname(public_path($master)), 0777, true);
    file_put_contents(public_path($master), '%PDF-1.4 master');

    $own = Translation::create(['delegation_id' => $usa->id, 'language' => 'English']);
    $theirs = Translation::create(['delegation_id' => $gbr->id, 'language' => 'Welsh']);
    $qtOwn = QuestionTranslation::create(['question_id' => $question->id, 'translation_id' => $own->id, 'content' => '<p>a</p>']);
    $qtTheirs = QuestionTranslation::create(['question_id' => $question->id, 'translation_id' => $theirs->id, 'content' => '<p>b</p>']);
    foreach ([$qtOwn, $qtTheirs] as $qt) {
        $path = 'pdfs/questions_translated/translation_'.$qt->id.'.pdf';
        Storage::disk('private_pdfs')->put($path, '%PDF-1.4 tr');
        $qt->forceFill(['file_path' => $path])->save();
    }

    $own->finalise($section->id, $owner);

    return compact('usa', 'gbr', 'owner', 'rival', 'host', 'section', 'question', 'master', 'own', 'theirs', 'qtOwn', 'qtTheirs');
}

function readUrls(array $fx): array
{
    return [
        '/pdfs/questions/question_'.$fx['question']->id.'.pdf',
        route('translationPDF.file', $fx['qtOwn']->id),
        route('translationPDF.file', $fx['qtTheirs']->id),
        route('downloads.downloadUntranslatedPdf', $fx['section']->id),
        route('downloads.downloadTranslatedPdf', [$fx['own']->id, $fx['section']->id]),
        route('downloads.downloadTranslatedPdf', [$fx['theirs']->id, $fx['section']->id]),
    ];
}

it('hides a private section\'s master and translation PDFs from a rival until the owner shares it', function () {
    $fx = sharingFixtures();

    foreach (readUrls($fx) as $url) {
        $this->actingAs($fx['rival'])->get($url)->assertNotFound();
    }

    $this->actingAs($fx['owner'])->post(route('sections.share', $fx['section']), ['shared' => 1])->assertRedirect();
    expect($fx['section']->fresh()->is_shared)->toBeTrue();
    foreach (readUrls($fx) as $url) {
        expect($this->actingAs($fx['rival'])->get($url)->getStatusCode())->toBe(200, $url);
    }

    $this->actingAs($fx['owner'])->post(route('sections.share', $fx['section']), ['shared' => 0])->assertRedirect();
    foreach (readUrls($fx) as $url) {
        $this->actingAs($fx['rival'])->get($url)->assertNotFound();
    }
    expect(AuditEvent::where('action', 'section.share')->count())->toBe(2);
    @unlink(public_path($fx['master']));
});

it('lists shared sections and every translation with delegation label and language, only while shared', function () {
    $fx = sharingFixtures();
    $this->actingAs($fx['rival'])->get(route('downloads.sectionsUntranslated'))->assertDontSee('USA practice');
    $this->actingAs($fx['rival'])->get(route('downloads.sectionsTranslated', $fx['own']->id))->assertForbidden()->assertDontSee('USA practice');

    $fx['section']->forceFill(['is_shared' => true])->save();
    $this->actingAs($fx['rival'])->get(route('downloads.sectionsUntranslated'))->assertSee('USA practice')->assertSee($fx['usa']->label);
    $this->actingAs($fx['rival'])->get(route('downloads.translations'))->assertSee($fx['usa']->label)->assertSee('English')->assertSee('Welsh');
    $this->actingAs($fx['rival'])->get(route('downloads.sectionsTranslated', $fx['own']->id))->assertOk()->assertSee('USA practice');
    @unlink(public_path($fx['master']));
});

it('lets only the owner or host toggle, and never a leader on a master section', function () {
    $fx = sharingFixtures();
    $master = Section::create(['title' => 'Official', 'description' => 'x']);

    $this->actingAs($fx['rival'])->post(route('sections.share', $fx['section']), ['shared' => 1])->assertNotFound();
    $this->actingAs($fx['owner'])->post(route('sections.share', $master), ['shared' => 1])->assertForbidden();
    expect($fx['section']->fresh()->is_shared)->toBeFalse()->and($master->fresh()->is_shared)->toBeFalse();

    $this->actingAs($fx['owner'])->post(route('sections.share', $fx['section']), ['shared' => 'junk'])->assertSessionHasErrors('shared');
    $this->actingAs($fx['host'])->post(route('sections.share', $master), ['shared' => 1])->assertRedirect();
    expect($master->fresh()->is_shared)->toBeTrue();

    config(['olym.demo.leader_authoring' => false]);
    $this->actingAs($fx['owner'])->post(route('sections.share', $fx['section']), ['shared' => 1])->assertForbidden();
    @unlink(public_path($fx['master']));
});

it('does not widen edit, marking, moderation or translation access for outsiders when shared', function () {
    $fx = sharingFixtures();
    $fx['section']->forceFill(['is_shared' => true])->save();
    $rival = $fx['rival'];

    $this->actingAs($rival)->get(route('sections.show', $fx['section']))->assertNotFound();
    $this->actingAs($rival)->put(route('sections.update', $fx['section']), ['title' => 'x', 'description' => 'y'])->assertNotFound();
    $this->actingAs($rival)->post(route('sections.share', $fx['section']), ['shared' => 0])->assertNotFound();
    $this->actingAs($rival)->post(route('questions.generate-pdf', $fx['question']->id))->assertNotFound();
    $this->actingAs($rival)->get(route('questions.editor', $fx['question']))->assertNotFound();
    $this->actingAs($rival)->get(route('comments.questions', $fx['section']))->assertNotFound();
    $this->actingAs($rival)->get(route('moderation.show', [$fx['gbr']->id, $fx['section']->id]))->assertNotFound();
    $this->actingAs($rival)->get(route('translations.questions', [$fx['theirs']->id, $fx['section']->id]))->assertNotFound();
    $this->actingAs($rival)->get(route('question-translation.editor', $fx['qtOwn']->id))->assertNotFound();
    $this->actingAs($rival)->post(route('translationPDF', $fx['qtOwn']->id))->assertNotFound();
    $this->actingAs($rival)->get(route('downloads.sectionsTranslated', $fx['own']->id))->assertOk();
    expect($fx['section']->fresh()->title)->toBe('USA practice');
    @unlink(public_path($fx['master']));
});

it('keeps path traversal blocked on the PDF routes while shared', function () {
    $fx = sharingFixtures();
    $fx['section']->forceFill(['is_shared' => true])->save();
    $this->actingAs($fx['rival']);

    foreach (['questions/../../.env', 'questions/..%2F..%2F.env', '../.env', 'questions_translated/translation_'.$fx['qtOwn']->id.'.pdf'] as $name) {
        $this->get('/pdfs/'.$name)->assertNotFound();
    }
    $this->get(route('translationPDF.file', 'abc'))->assertNotFound();
    $this->get('/translationPDF/0/file')->assertNotFound();
    @unlink(public_path($fx['master']));
});

it('serves a shared master section to every user', function () {
    $fx = sharingFixtures();
    $master = Section::create(['title' => 'Official', 'description' => 'x', 'is_shared' => false]);
    $master->forceFill(['is_shared' => true])->save();
    $q = Question::create(['section_id' => $master->id, 'title' => 'Official Q']);
    $path = 'pdfs/questions/question_'.$q->id.'.pdf';
    file_put_contents(public_path($path), '%PDF-1.4');
    $this->actingAs($fx['rival'])->get('/pdfs/questions/question_'.$q->id.'.pdf')->assertOk();
    @unlink(public_path($path));
    @unlink(public_path($fx['master']));
});

it('keeps another delegation\'s unfinished translation private even while the section is shared', function () {
    $fx = sharingFixtures();
    $fx['own']->reopen($fx['section']->id);
    $fx['section']->forceFill(['is_shared' => true])->save();
    $rival = $fx['rival'];

    $this->actingAs($rival)->get(route('translationPDF.file', $fx['qtOwn']->id))->assertForbidden();
    $this->actingAs($rival)->get(route('downloads.downloadTranslatedPdf', [$fx['own']->id, $fx['section']->id]))->assertForbidden();
    $this->actingAs($rival)->get(route('downloads.sectionsTranslated', $fx['own']->id))->assertForbidden();
    $this->actingAs($rival)->get(route('downloads.translations'))->assertDontSee(route('downloads.sectionsTranslated', $fx['own']->id))->assertSee(route('downloads.sectionsTranslated', $fx['theirs']->id));
    $this->actingAs($rival)->get('/pdfs/questions/question_'.$fx['question']->id.'.pdf')->assertOk();
    $this->actingAs($fx['owner'])->get(route('translationPDF.file', $fx['qtOwn']->id))->assertOk();

    $fx['own']->finalise($fx['section']->id, $fx['owner']);
    $this->actingAs($rival)->get(route('translationPDF.file', $fx['qtOwn']->id))->assertOk();
    @unlink(public_path($fx['master']));
});
