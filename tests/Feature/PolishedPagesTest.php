<?php

use App\Ai\Limits\FeatureLimits;
use App\Models\Delegation;
use App\Models\MarkModeration;
use App\Models\Poll;
use App\Models\QuestionTranslation;
use App\Models\Section;
use App\Models\Student;
use App\Models\Translation;
use App\Models\User;
use App\Support\PdfFont;
use App\Support\Results\ResultsPublication;
use Database\Factories\QuestionFactory;

beforeEach(function () {
    $this->delegation = Delegation::factory()->create();
    $this->section = Section::factory()->create();
    QuestionFactory::new()->create(['section_id' => $this->section->id]);
    $this->student = Student::factory()->create(['delegation_id' => $this->delegation->id]);
    $this->translation = Translation::factory()->create(['delegation_id' => $this->delegation->id]);
    $this->poll = Poll::factory()->create();
    $this->leader = User::factory()->withoutRole()->create();
    $this->leader->grantRole('leader', $this->delegation);
    $this->host = User::factory()->create(['role_id' => 1]);
});

function polishedRoutes($t): array
{
    return [
        route('moderation.index'),
        route('moderation.sections', $t->delegation->id),
        route('moderation.show', [$t->delegation->id, $t->section->id]),
        route('students.index'),
        route('students.show', $t->student),
        route('students.edit', $t->student),
        route('student.create'),
        route('showcase'),
        route('voting.index'),
        route('voting.show', $t->poll),
        route('results.index'),
        route('translation.index'),
        route('comments'),
        route('submissions.index'),
        route('profile'),
    ];
}

$hostOnly = fn ($t) => [
    route('users.index'), route('users.create'), route('users.grants', $t->leader), route('delegations.index'), route('delegations.create'),
    route('ui-translations.index'), route('ai.settings'), route('ai.usage'), route('ai.adapters'), route('audit.index'),
];

test('polished pages render in French and Chinese for the leader', function (string $locale) {
    $this->leader->forceFill(['locale' => $locale])->save();
    foreach (polishedRoutes($this) as $url) {
        $this->actingAs($this->leader->fresh())->get($url)->assertSuccessful()->assertSee('<html lang="'.str_replace('_', '-', $locale), false);
    }
})->with(['fr', 'zh_CN']);

test('polished pages and admin pages render in French and Chinese for the host', function (string $locale) use ($hostOnly) {
    $this->host->forceFill(['locale' => $locale])->save();
    foreach (array_merge(polishedRoutes($this), $hostOnly($this)) as $url) {
        $this->actingAs($this->host->fresh())->get($url)->assertSuccessful();
    }
})->with(['fr', 'zh_CN']);

test('login and forgot-password render in French and Chinese', function (string $locale) {
    $this->withSession(['locale' => $locale]);
    foreach (['/login', '/forgot-password'] as $url) {
        $this->get($url)->assertSuccessful();
    }
})->with(['fr', 'zh_CN']);

test('refusal messages from models and support classes are translated', function () {
    app()->setLocale('fr');
    $error = MarkModeration::review($this->delegation->id, $this->section->id, true, $this->host);
    expect($error)->not->toContain('The marks are')->and($error)->toContain('soumises');
    expect(FeatureLimits::label('translation'))->toBe('traduction par IA');
    app()->setLocale('zh_CN');
    expect(ResultsPublication::unpublish($this->host, 'x'))->toBe('成绩尚未公布。');
});

test('the PDF font follows the printed text, not the viewer locale', function () {
    $font = PdfFont::class;
    expect($font::detect('Mechanics, section 1'))->toBe('latin')
        ->and($font::detect('<p>力学：斜面上的抛体</p>'))->toBe('zh')
        ->and($font::detect(['title' => 'Mécanique'], '力学'))->toBe('zh')
        ->and($font::detect('<p>力学の問題 ひらがな</p>'))->toBe('ja')
        ->and($font::detect('<p>カタカナ</p>'))->toBe('ja')
        ->and($font::detect('<p>Chinese comma，and 。</p>'))->toBe('zh')
        ->and($font::fontFace('latin'))->toBe('')->and($font::family('latin'))->toStartWith("'DejaVu Sans'")
        ->and($font::fontFace('zh'))->toContain('OlymCjk')->and($font::fontFace('ja'))->toContain('OlymJp')
        ->and(file_exists(resource_path('fonts/DroidSansFallbackSubset.ttf')))->toBeTrue()
        ->and(file_exists(resource_path('fonts/NotoSansJP-Regular.ttf')))->toBeTrue();

    $question = QuestionFactory::new()->create(['title' => 'Mechanics', 'content' => '<p>English only</p>']);
    $zh = QuestionTranslation::factory()->create(['question_id' => $question->id, 'content' => '<p>力学问题</p>']);
    foreach (['en', 'zh_CN'] as $locale) {
        app()->setLocale($locale);
        $html = view('pdf_layouts.pdf_template_question', ['question' => $zh, 'title' => 'Mechanics'])->render();
        expect($html)->toContain('OlymCjk');
    }
    foreach (['en', 'zh_CN'] as $locale) {
        app()->setLocale($locale);
        expect(view('pdf_layouts.pdf_template_question', ['question' => $question, 'title' => 'Mechanics'])->render())->not->toContain('OlymCjk');
    }
    app()->setLocale('zh_CN');

    $this->host->forceFill(['locale' => 'zh_CN'])->save();
    $response = $this->actingAs($this->host->fresh())->get(route('results.pdf'))->assertSuccessful();
    expect($response->headers->get('content-type'))->toContain('pdf');
});

test('a delegation label carries its code so same-named delegations differ', function () {
    $a = Delegation::factory()->create(['name' => 'United States', 'code' => 'USA-10']);
    $b = Delegation::factory()->create(['name' => 'United States', 'code' => 'USA-11']);

    expect($a->label)->toBe('United States (USA-10)')
        ->and($b->label)->not->toBe($a->label);
});

test('the PDF font for Han-only text follows the translation language', function () {
    $font = PdfFont::class;
    $han = $font::detect('<p>力学问题 体積</p>');
    expect($han)->toBe('zh')
        ->and($font::forLanguage('Japanese', $han))->toBe('ja')
        ->and($font::forLanguage('日本語', $han))->toBe('ja')
        ->and($font::forLanguage('Korean', $han))->toBe('ko')
        ->and($font::forLanguage('Traditional Chinese', $han))->toBe('zh_tw')
        ->and($font::forLanguage('zh-TW', $han))->toBe('zh_tw')
        ->and($font::forLanguage('Chinese', $han))->toBe('zh')
        ->and($font::forLanguage('Simplified Chinese', $han))->toBe('zh')
        ->and($font::forLanguage(null, $han))->toBe('zh')
        ->and($font::forLanguage('Japanese', 'latin'))->toBe('latin')
        ->and($font::detect('<p>안녕하세요 力学</p>'))->toBe('ko')
        ->and($font::detect('<p>かな 한국</p>'))->toBe('ja')
        ->and($font::forLanguage('Traditional Chinese', 'ko'))->toBe('ko');

    expect($font::fontFace('ko'))->toContain('OlymKr')->and($font::fontFace('zh_tw'))->toContain('OlymTc')
        ->and($font::family('ko'))->toStartWith("'OlymKr'")
        ->and(file_exists(resource_path('fonts/NotoSansKR-Regular.ttf')))->toBeTrue()
        ->and(file_exists(resource_path('fonts/NotoSansTC-Regular.ttf')))->toBeTrue();

    $question = QuestionFactory::new()->create(['title' => 'Mechanics']);
    foreach (['Japanese' => 'OlymJp', 'Korean' => 'OlymKr', 'Traditional Chinese' => 'OlymTc', 'Chinese' => 'OlymCjk'] as $language => $family) {
        $qt = QuestionTranslation::factory()->create(['question_id' => $question->id, 'content' => '<p>体積問題</p>']);
        $html = view('pdf_layouts.pdf_template_question', ['question' => $qt, 'title' => 'Mechanics', 'language' => $language])->render();
        expect($html)->toContain("font-family: '$family'");
    }
    $qt = QuestionTranslation::factory()->create(['question_id' => $question->id, 'content' => '<p>안녕하세요</p>']);
    expect(view('pdf_layouts.pdf_template_question', ['question' => $qt, 'title' => 'Mechanics'])->render())->toContain("'OlymKr'");

    // The section PDFs: a translated one follows the translation's language, a source one the site's.
    $section = $question->section;
    $data = ['section' => $section, 'sectionTitle' => 'Mechanics', 'frontPages' => [], 'header' => (object) ['content' => '', 'image_path' => null], 'footer' => '', 'final' => false,
        'items' => [['title' => 'Q1', 'content' => '<p>体積問題</p>', 'long' => false]]];
    expect(view('pdf_layouts.translated-section-wrapper', $data + ['language' => 'Korean'])->render())->toContain("font-family: 'OlymKr'");
    app()->instance('olym.source-language', 'Japanese'); // SourceLanguage's per-request memo
    expect(view('pdf_layouts.untranslated-section-wrapper', $data)->render())->toContain("font-family: 'OlymJp'");
});
