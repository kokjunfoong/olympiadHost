<?php

namespace App\Support;

use App\Models\QuestionTranslation;
use App\Models\Translation;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;

/** The stored PDF of one translated question; a final one carries a FINAL mark. Stored on a private disk. */
final class TranslationPdf
{
    public const DISK = 'private_pdfs';

    /**
     * Run $render with the app locale set to the translation's language (unknown languages keep the current one).
     *
     * @template T
     *
     * @param  callable(): T  $render
     * @return T
     */
    public static function inDocumentLocale(?Translation $translation, callable $render): mixed
    {
        $previous = app()->getLocale();
        app()->setLocale($translation?->documentLocale() ?? $previous);
        try {
            return $render();
        } finally {
            app()->setLocale($previous);
        }
    }

    public static function render(QuestionTranslation $questionTranslation): void
    {
        $pdf = self::inDocumentLocale($questionTranslation->translation, fn () => Pdf::loadView('pdf_layouts/pdf_template_question', [
            'question' => $questionTranslation,
            'title' => $questionTranslation->displayTitle(),
            'final' => $questionTranslation->isFinal(),
            'language' => $questionTranslation->translation->language,
        ])->output());

        $pdfPath = 'pdfs/questions_translated/translation_'.$questionTranslation->id.'.pdf';
        Storage::disk(self::DISK)->put($pdfPath, $pdf);

        $questionTranslation->file_path = $pdfPath;
        $questionTranslation->save();
    }

    /** Finalising regenerates the section's stored PDFs so none is left unmarked. */
    public static function refreshSection(Translation $translation, int|string $sectionId): void
    {
        foreach (self::ofSection($translation, $sectionId) as $questionTranslation) {
            self::render($questionTranslation);
        }
    }

    /** Reopening drops stored PDFs that still say FINAL. */
    public static function forget(Translation $translation, int|string $sectionId): void
    {
        foreach (self::ofSection($translation, $sectionId) as $questionTranslation) {
            if ($questionTranslation->file_path) {
                Storage::disk(self::DISK)->delete($questionTranslation->file_path);
                $questionTranslation->forceFill(['file_path' => null])->save();
            }
        }
    }

    private static function ofSection(Translation $translation, int|string $sectionId)
    {
        return QuestionTranslation::where('translation_id', $translation->id)
            ->whereHas('question', fn ($q) => $q->where('section_id', $sectionId))->get();
    }
}
