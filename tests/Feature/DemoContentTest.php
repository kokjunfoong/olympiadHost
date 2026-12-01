<?php

use App\Models\Addition;
use App\Models\Delegation;
use App\Models\FrontPageTranslation;
use App\Models\Mark;
use App\Models\MarkModeration;
use App\Models\Question;
use App\Models\QuestionTranslation;
use App\Models\Section;
use App\Models\SectionFrontPage;
use App\Models\Translation;
use App\Support\RichText;
use Database\Seeders\Demo\DemoContent;
use Database\Seeders\DemoSeeder;

beforeEach(fn () => $this->seed(DemoSeeder::class));

/** @return list<string> the numbers in table cells, in order */
function tableNumbers(string $html): array
{
    preg_match_all('#<td>(\d[\d.]*)</td>#', $html, $m);

    return $m[1];
}

it('seeds seven sections of three problems each, with max marks equal to the sum of the parts', function () {
    $sections = Section::with('questions')->orderBy('id')->get();

    expect($sections)->toHaveCount(7)
        ->and($sections->pluck('title')->all())->toContain('Mechanics', 'Electromagnetism', 'Thermodynamics', 'Optics', 'Number Theory', 'Combinatorics');

    foreach ($sections as $section) {
        expect($section->questions)->toHaveCount(3);
        foreach ($section->questions as $question) {
            preg_match_all('#<em>\[(\d+) marks\]</em>#', $question->content, $parts);
            expect(array_sum($parts[1]))->toBe((int) $question->max_marks, $question->title)
                ->and(count($parts[1]))->toBeGreaterThanOrEqual(3)
                ->and($question->content)->toContain('<table>');
        }
    }
    expect(Question::count())->toBe(21);
});

it('has a delegation-owned shared section next to the official ones', function () {
    $optics = Section::where('title', 'Optics')->sole();

    expect($optics->owner_delegation_id)->toBe(Delegation::where('tag', 'CHN')->value('id'))
        ->and($optics->is_shared)->toBeTrue()
        ->and(Section::whereNull('owner_delegation_id')->where('is_shared', false)->count())->toBe(6)
        ->and(Section::where('is_shared', true)->count())->toBe(1);
});

it('gives every section a cover, general instructions and a marking scheme in order', function () {
    foreach (Section::all() as $section) {
        expect($section->frontPages->pluck('position')->all())->toBe([1, 2, 3])
            ->and(str_starts_with($section->title, $section->frontPages[0]->title))->toBeTrue()
            ->and($section->frontPages->pluck('title')->slice(1)->values()->all())->toBe(['General instructions', 'Marking scheme'])
            ->and($section->frontPages[0]->content)->toContain('14 July 2027')
            ->and($section->frontPages[2]->content)->toContain('<table>');
    }
    expect(SectionFrontPage::count())->toBe(21);
});

it('translates every question and front page into each language, keeping numbers identical', function () {
    $languages = ['ms' => 'Malay', 'fr' => 'French', 'zh' => 'Chinese (Simplified)', 'es' => 'Spanish'];
    foreach ($languages as $language) {
        $translation = Translation::where('language', $language)->sole();
        $rows = QuestionTranslation::where('translation_id', $translation->id)->get();
        $filled = $rows->filter(fn ($r) => $r->content !== '');

        expect($rows)->toHaveCount(21)
            ->and($filled->count())->toBeGreaterThanOrEqual(18);
        foreach ($filled as $row) {
            $master = $row->question->content;
            if (str_contains($row->content, '<table>')) {
                expect(tableNumbers($row->content))->toBe(tableNumbers($master), $language.' '.$row->question->title);
            }
            expect(RichText::clean($row->content))->toContain('<p>');
            if (str_contains($row->content, '<table>')) {
                expect(RichText::clean($row->content))->toContain('<table>', '<strong>(a)</strong>');
            }
        }
    }

    $jp = Translation::where('language', 'Japanese')->sole();
    $jpRows = QuestionTranslation::where('translation_id', $jp->id)->where('content', '!=', '')->get();
    expect($jpRows)->toHaveCount(21)
        ->and($jpRows->first()->content)->toMatch('/\p{Hiragana}/u')
        ->and(FrontPageTranslation::where('translation_id', $jp->id)->count())->toBe(21);

    $fr = Translation::where('language', 'French')->sole();
    expect(FrontPageTranslation::where('translation_id', $fr->id)->count())->toBe(21);
});

it('leaves some translations unfinished and finalises the finished shared ones', function () {
    $es = Translation::where('language', 'Spanish')->sole();
    $experimental = Section::where('title', 'like', 'Experimental%')->sole();
    $optics = Section::where('title', 'Optics')->sole();

    expect(QuestionTranslation::where('translation_id', $es->id)->whereIn('question_id', $experimental->questions->pluck('id'))->where('content', '!=', '')->count())->toBe(0)
        ->and($es->isFinal($optics->id))->toBeTrue()
        ->and(Translation::where('language', 'Malay')->sole()->isFinal($optics->id))->toBeFalse()
        ->and(Translation::where('language', 'Japanese')->sole()->finalisations()->count())->toBe(0);
});

it('has marks within each question maximum and one section in several moderation states', function () {
    foreach (Mark::with('student')->get() as $mark) {
        expect($mark->marks)->toBeLessThanOrEqual(Question::find($mark->question_id)->max_marks);
    }
    $states = MarkModeration::pluck('state')->unique()->all();

    expect($states)->toContain('moderated', 'submitted', 'open')
        ->and(MarkModeration::where('review_status', 'sent_back')->exists())->toBeTrue();
});

it('gives every finished translation a translated title and none the master title', function () {
    foreach (['Malay', 'French', 'Chinese (Simplified)', 'Japanese', 'Spanish'] as $language) {
        $translation = Translation::where('language', $language)->sole();
        foreach (QuestionTranslation::where('translation_id', $translation->id)->with('question')->get() as $row) {
            if ($row->content === '') {
                expect($row->title)->toBeNull();
            } else {
                expect($row->title)->not->toBeEmpty()->not->toBe($row->question->title);
            }
        }
    }
    $fr = QuestionTranslation::where('translation_id', Translation::where('language', 'French')->value('id'))->whereHas('question', fn ($q) => $q->where('title', 'Rotating rod'))->sole();

    expect($fr->title)->toBe('Tige en rotation')->and($fr->displayTitle())->toBe('Tige en rotation');
    $fr->update(['title' => ' ']);
    expect($fr->fresh()->displayTitle())->toBe('Rotating rod');
});

it('prints translated question and section titles in the translated PDFs', function () {
    $fr = Translation::where('language', 'French')->sole();
    $mechanics = Section::where('title', 'Mechanics')->sole();
    $html = fn () => view('pdf_layouts.translated-section-wrapper', [
        'section' => $mechanics, 'sectionTitle' => 'Mécanique', 'final' => false, 'frontPages' => [],
        'header' => Addition::where('type', 'header')->first() ?? new Addition(['content' => '']), 'footer' => '',
        'items' => QuestionTranslation::where('translation_id', $fr->id)->whereIn('question_id', $mechanics->questions->pluck('id'))->get()->map(fn ($r) => ['title' => $r->displayTitle(), 'content' => $r->content, 'long' => false]),
    ])->render();

    expect($html())->toContain('Tige en rotation')->toContain('Mécanique')->not->toContain('Rotating rod')->not->toContain('Section: Mechanics');
});

it('leaves no simulation placeholder text after seeding on top of the simulation', function () {
    $mechanics = Section::where('title', 'Mechanics')->sole();
    $english = Translation::factory()->create(['language' => 'English (US)', 'delegation_id' => Delegation::factory()->create(['tag' => 'USA'])->id]);
    $italian = Translation::factory()->create(['language' => 'Italian', 'delegation_id' => $english->delegation_id]);
    foreach ($mechanics->questions as $i => $question) {
        QuestionTranslation::create(['question_id' => $question->id, 'translation_id' => $english->id, 'content' => '<p>English text of 1.'.($i + 1).'</p>', 'file_path' => 'pdfs/questions_translated/missing.pdf']);
        QuestionTranslation::create(['question_id' => $question->id, 'translation_id' => $italian->id, 'content' => '<p>AI translated text</p>']);
    }
    $malay = Translation::where('language', 'Malay')->sole();
    QuestionTranslation::where('translation_id', $malay->id)->first()->update(['content' => '<p>Malay text of 1.1</p>']);

    (new DemoContent)->run();

    expect(QuestionTranslation::where('content', 'like', '%text of %')->orWhere('content', 'like', '%AI translated text%')->count())->toBe(0);
    foreach ($mechanics->questions as $question) {
        expect(QuestionTranslation::where('translation_id', $english->id)->where('question_id', $question->id)->value('content'))->toBe($question->fresh()->content)
            ->and(QuestionTranslation::where('translation_id', $italian->id)->where('question_id', $question->id)->value('content'))->toBe('');
    }
    expect(QuestionTranslation::where('translation_id', $malay->id)->orderBy('id')->first()->content)->toContain('<table>');
});

it('is idempotent', function () {
    $counts = fn () => [Section::count(), Question::count(), QuestionTranslation::count(), SectionFrontPage::count(), Mark::count(), MarkModeration::count(), Delegation::count()];
    $before = $counts();

    (new DemoContent)->run();

    expect($counts())->toBe($before);
});
