<?php

use App\Models\Translation;
use App\Support\TranslationPdf;
use Tests\TestCase;

uses(TestCase::class);

it('maps translation languages to app locales and leaves unknown ones alone', function (string $language, ?string $locale) {
    expect((new Translation(['language' => $language]))->documentLocale())->toBe($locale);
})->with([
    ['French', 'fr'], [' français ', 'fr'], ['Chinese', 'zh_CN'], ['简体中文', 'zh_CN'], ['Malay', 'ms'],
    ['Español', 'es'], ['English', 'en'], ['Japanese', null], ['Welsh', null], ['', null],
]);

it('renders in the translation\'s language and restores the viewer\'s locale, even on failure', function () {
    app()->setLocale('zh_CN');
    $french = new Translation(['language' => 'French']);

    expect(TranslationPdf::inDocumentLocale($french, fn () => __('pdf.section_title', ['title' => 'X'])))->toBe(trans('pdf.section_title', ['title' => 'X'], 'fr'))->not->toBe(trans('pdf.section_title', ['title' => 'X'], 'zh_CN'))
        ->and(app()->getLocale())->toBe('zh_CN');
    expect(TranslationPdf::inDocumentLocale(new Translation(['language' => 'Welsh']), fn () => app()->getLocale()))->toBe('zh_CN');
    expect(fn () => TranslationPdf::inDocumentLocale($french, fn () => throw new RuntimeException('boom')))->toThrow(RuntimeException::class);
    expect(app()->getLocale())->toBe('zh_CN');
});
