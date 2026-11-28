<?php

use App\Models\Delegation;
use App\Models\Poll;
use App\Models\Section;
use App\Models\Student;
use App\Models\Translation;
use App\Models\User;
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
    $error = \App\Models\MarkModeration::review($this->delegation->id, $this->section->id, true, $this->host);
    expect($error)->not->toContain('The marks are')->and($error)->toContain('soumises');
    expect(\App\Ai\Limits\FeatureLimits::label('translation'))->toBe('traduction par IA');
    app()->setLocale('zh_CN');
    expect(\App\Support\Results\ResultsPublication::unpublish($this->host, 'x'))->toBe('成绩尚未公布。');
});

test('zh_CN PDFs use the bundled CJK font and other locales keep DejaVu', function () {
    app()->setLocale('en');
    expect(\App\Support\PdfFont::fontFace())->toBe('')->and(\App\Support\PdfFont::family())->toStartWith("'DejaVu Sans'");
    app()->setLocale('zh_CN');
    expect(\App\Support\PdfFont::fontFace())->toContain('OlymCjk')->and(file_exists(resource_path('fonts/DroidSansFallbackSubset.ttf')))->toBeTrue();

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
