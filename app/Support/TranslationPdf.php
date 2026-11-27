<?php

namespace App\Support;

use App\Models\QuestionTranslation;
use App\Models\Translation;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\File;

/** The stored PDF of one translated question; a final one carries a FINAL mark. */
final class TranslationPdf
{
    public static function render(QuestionTranslation $questionTranslation): void
    {
        $pdf = Pdf::loadView('pdf_layouts/pdf_template_question', [
            'question' => $questionTranslation,
            'title' => $questionTranslation->question->title,
            'final' => $questionTranslation->isFinal(),
        ]);

        $pdfPath = 'pdfs/questions_translated/translation_'.$questionTranslation->id.'.pdf';
        File::ensureDirectoryExists(dirname(public_path($pdfPath)));
        $pdf->save(public_path($pdfPath));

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
                File::delete(public_path($questionTranslation->file_path));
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
