<?php

use App\Models\Addition;
use App\Models\AuditEvent;
use App\Models\Delegation;
use App\Models\FrontPageTranslation;
use App\Models\Question;
use App\Models\QuestionTranslation;
use App\Models\Section;
use App\Models\Translation;
use App\Models\User;

beforeEach(function () {
    config(['olym.demo.leader_authoring' => true]);
    Addition::updateOrCreate(['type' => 'header'], ['content' => '<p>HDRTXT</p>']);
    Addition::updateOrCreate(['type' => 'footer'], ['content' => '<p>FTRTXT</p>']);
    $this->usa = Delegation::factory()->create(['name' => 'USA']);
    $this->gbr = Delegation::factory()->create(['name' => 'GBR']);
    $this->host = User::factory()->withoutRole()->create();
    $this->host->grantRole('host');
    $this->leader = User::factory()->withoutRole()->create();
    $this->leader->grantRole('leader', $this->usa);
    $this->other = User::factory()->withoutRole()->create();
    $this->other->grantRole('leader', $this->gbr);
    $this->section = Section::create(['title' => 'SECTITLE', 'description' => 'd']);
    $this->question = Question::create(['section_id' => $this->section->id, 'title' => 'FIRSTQTITLE', 'content' => '<p>FIRSTQBODY</p>']);
});

function pagesOf(string $pdf): array
{
    $file = tempnam(sys_get_temp_dir(), 'fp');
    file_put_contents($file, $pdf);
    preg_match('/Pages:\s+(\d+)/', shell_exec('pdfinfo '.escapeshellarg($file)), $m);
    $out = [];
    foreach (range(1, (int) $m[1]) as $p) {
        $out[$p] = shell_exec('pdftotext -layout -f '.$p.' -l '.$p.' '.escapeshellarg($file).' -');
    }
    unlink($file);

    return $out;
}

it('adds, sanitises, reorders and deletes front pages with audit', function () {
    $this->actingAs($this->host)->post(route('front-pages.store', $this->section), ['title' => 'Cover', 'content' => '<p>COVERTXT</p><script>alert(1)</script>'])->assertRedirect();
    $this->actingAs($this->host)->post(route('front-pages.store', $this->section), ['title' => 'Rules', 'content' => '<p>RULESTXT</p>'])->assertRedirect();
    [$cover, $rules] = $this->section->frontPages()->get()->all();
    expect($cover->content)->not->toContain('script')->and($cover->content)->toContain('COVERTXT');

    $this->actingAs($this->host)->post(route('front-pages.move', [$this->section, $rules]), ['direction' => 'up'])->assertRedirect();
    expect($this->section->frontPages()->pluck('title')->all())->toBe(['Rules', 'Cover']);

    $this->actingAs($this->host)->put(route('front-pages.update', [$this->section, $cover]), ['title' => 'Cover 2', 'content' => '<p>x</p>'])->assertRedirect();
    $this->actingAs($this->host)->get(route('sections.show', $this->section))->assertOk()->assertSee('Cover 2');
    $this->actingAs($this->host)->get(route('front-pages.edit', [$this->section, $cover]))->assertOk();
    $this->actingAs($this->host)->delete(route('front-pages.destroy', [$this->section, $rules]))->assertRedirect();
    expect($this->section->frontPages()->count())->toBe(1);
    expect(AuditEvent::pluck('action')->all())->toContain('section.front_page.create', 'section.front_page.move', 'section.front_page.update', 'section.front_page.delete');
});

it('lets a leader edit own section front pages only', function () {
    $own = Section::create(['title' => 'Own', 'description' => 'd', 'owner_delegation_id' => $this->usa->id]);
    $this->actingAs($this->leader)->post(route('front-pages.store', $own), ['title' => 'Cover'])->assertRedirect();
    $this->actingAs($this->other)->post(route('front-pages.store', $own), ['title' => 'Hack'])->assertNotFound();
    $this->actingAs($this->leader)->post(route('front-pages.store', $this->section), ['title' => 'Hack'])->assertForbidden();
    $page = $own->frontPages()->first();
    $this->actingAs($this->other)->put(route('front-pages.update', [$own, $page]), ['title' => 'Hack'])->assertNotFound();
    expect($own->frontPages()->count())->toBe(1);
});

it('prints each front page on its own page before the questions', function () {
    $this->section->frontPages()->create(['position' => 1, 'title' => 'FPONE', 'content' => '<p>BODYONE</p>']);
    $this->section->frontPages()->create(['position' => 2, 'title' => 'FPTWO', 'content' => '<p>BODYTWO</p>']);
    $pages = pagesOf($this->actingAs($this->host)->get(route('downloads.downloadUntranslatedPdf', $this->section->id))->getContent());

    expect($pages[1])->toContain('BODYONE')->not->toContain('BODYTWO')->toContain('HDRTXT')->toContain('FTRTXT')
        ->and($pages[2])->toContain('BODYTWO')
        ->and($pages[3])->toContain('FIRSTQTITLE')->and(count($pages))->toBe(3);
});

it('is unchanged without front pages', function () {
    $pages = pagesOf($this->actingAs($this->host)->get(route('downloads.downloadUntranslatedPdf', $this->section->id))->getContent());
    expect(count($pages))->toBe(1)->and($pages[1])->toContain('FIRSTQTITLE');
});

it('translates front pages, falls back to the original, and locks when final', function () {
    $page = $this->section->frontPages()->create(['position' => 1, 'title' => 'Cover', 'content' => '<p>ORIGCOVER</p>']);
    $rules = $this->section->frontPages()->create(['position' => 2, 'title' => 'Rules', 'content' => '<p>ORIGRULES</p>']);
    $translation = Translation::factory()->create(['delegation_id' => $this->usa->id, 'language' => 'French']);
    QuestionTranslation::create(['question_id' => $this->question->id, 'translation_id' => $translation->id, 'content' => '<p>Q</p>']);
    $url = route('translations.frontPage.update', [$translation->id, $this->section->id, $page->id]);

    $this->actingAs($this->leader)->get(route('translations.questions', [$translation->id, $this->section->id]))->assertOk()->assertSee('Cover');
    $this->actingAs($this->leader)->get(route('translations.frontPage', [$translation->id, $this->section->id, $page->id]))->assertOk();
    $this->actingAs($this->leader)->put($url, ['title' => 'Couverture', 'content' => '<p>COUVERTURETXT</p><script>x</script>'])->assertRedirect();
    expect(FrontPageTranslation::first()->content)->not->toContain('script');
    $this->actingAs($this->other)->put($url, ['title' => 'x'])->assertForbidden();

    $pdf = $this->actingAs($this->leader)->get(route('downloads.downloadTranslatedPdf', [$translation->id, $this->section->id]))->getContent();
    $pages = pagesOf($pdf);
    expect($pages[1])->toContain('COUVERTURETXT')->not->toContain('ORIGCOVER')
        ->and($pages[2])->toContain('ORIGRULES');

    $translation->finalise($this->section->id, $this->leader);
    $this->actingAs($this->leader)->put($url, ['title' => 'Changed', 'content' => '<p>NO</p>'])->assertForbidden();
    expect(FrontPageTranslation::first()->title)->toBe('Couverture');
});
