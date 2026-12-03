<?php

namespace App\Support;

use App\Models\Question;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\File;

/** The stored master PDF of one question, on the public disk path the editor links to. */
final class QuestionPdf
{
    public static function render(Question $question): void
    {
        $pdf = SourceLanguage::inLocale(fn () => Pdf::loadView('pdf_layouts/pdf_template_question', ['question' => $question, 'title' => $question->title, 'language' => SourceLanguage::current()]));

        $pdfPath = 'pdfs/questions/question_'.$question->id.'.pdf';
        File::ensureDirectoryExists(dirname(public_path($pdfPath)));
        $pdf->save(public_path($pdfPath));

        $question->file_path = $pdfPath;
        $question->save();
    }
}
