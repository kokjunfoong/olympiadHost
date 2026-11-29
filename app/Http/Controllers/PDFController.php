<?php

namespace App\Http\Controllers;

use App\Models\Addition;
use App\Models\Question;
use App\Models\QuestionTranslation;
use App\Models\FrontPageTranslation;
use App\Models\Section;
use App\Models\Translation;
use App\Support\TranslationPdf;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

class PDFController extends Controller
{
    // Method to generate and store the PDF for a specific question
    public function generatePDF($id)
    {
        // Fetch the question from the database
        $question = Question::findOrFail($id);

        // Prepare the data for the PDF
        $data = ['question' => $question,
            'title' => $question->title];

        // Generate the PDF
        $pdf = Pdf::loadView('pdf_layouts/pdf_template_question', $data);

        // Define the file path in the public directory
        $pdfPath = 'pdfs/questions/question_'.$id.'.pdf';

        // Save the PDF to the public directory
        File::ensureDirectoryExists(dirname(public_path($pdfPath)));
        $pdf->save(public_path($pdfPath));

        // Store the path in the database
        $question->file_path = $pdfPath;
        $question->save();

        // Redirect to the editor page with a success message
        return redirect()->route('questions.editor', ['question' => $question])->with('success', __('common.pdf_generated_successfully'));
    }

    public function translationPDF($questionTranslationId)
    {
        $questionTranslation = QuestionTranslation::findOrFail($questionTranslationId);
        TranslationPdf::render($questionTranslation);

        return redirect()->route('question-translation.editor', [
            'questionTranslation' => $questionTranslation])->with('success', __('common.pdf_generated_successfully'));
    }

    /** Streams a stored translation PDF; the route's check.translation.delegation decides who may see it. */
    public function translationFile($questionTranslationId)
    {
        $questionTranslation = QuestionTranslation::findOrFail($questionTranslationId);
        $disk = Storage::disk(TranslationPdf::DISK);
        abort_unless($questionTranslation->file_path && $disk->exists($questionTranslation->file_path), 404);

        return $disk->response($questionTranslation->file_path, 'translation_'.$questionTranslation->id.'.pdf', ['Content-Type' => 'application/pdf'], 'inline');
    }

    // Generate PDF for untranslated questions
    public function downloadUntranslatedSectionPDF($sectionId)
    {
        $section = Section::with(['questions', 'frontPages'])->findOrFail($sectionId);

        $header = Addition::where('type', 'header')->first();
        $footer = Addition::where('type', 'footer')->first();

        $frontPages = $section->frontPages->map(fn ($page) => ['title' => $page->title, 'content' => $page->content]);

        $items = $section->questions->map(fn ($question) => [
            'title' => $question->title,
            'content' => $question->content,
            'long' => false,
        ]);

        $pdf = Pdf::loadView('pdf_layouts.untranslated-section-wrapper', [
            'section' => $section,
            'items' => $items,
            'frontPages' => $frontPages,
            'header' => $header,
            'footer' => $footer?->content ?? '',
        ]);

        return $pdf->download('untranslated-section-'.$section->id.'.pdf');
    }

    public function downloadTranslatedSectionPDF($translationId, $sectionId)
    {
        // Fetch the section
        $section = Section::findOrFail($sectionId);
        $final = Translation::findOrFail($translationId)->isFinal($sectionId);

        // Find Questions belonging to the section
        $questionIds = Question::where('section_id', $sectionId)->pluck('id');

        // Fetch all QuestionTranslations for the given section and translation
        $questionTranslations = QuestionTranslation::whereIn('question_id', $questionIds)
            ->where('translation_id', $translationId)
            ->orderBy('created_at', 'asc')
            ->get();

        // Fetch header and footer
        $header = Addition::where('type', 'header')->first();
        $footer = Addition::where('type', 'footer')->first();

        $translatedPages = FrontPageTranslation::where('translation_id', $translationId)->get()->keyBy('front_page_id');
        $frontPages = $section->frontPages()->get()->map(function ($page) use ($translatedPages) {
            $mine = $translatedPages->get($page->id);

            return ['title' => $mine?->title ?: $page->title, 'content' => $mine ? $mine->content : $page->content];
        });

        $items = $questionTranslations->map(fn ($questionTranslation) => [
            'title' => $questionTranslation->question->title,
            'content' => $questionTranslation->content,
            'long' => false,
        ]);

        $pdf = Pdf::loadView('pdf_layouts.translated-section-wrapper', [
            'section' => $section,
            'items' => $items,
            'frontPages' => $frontPages,
            'header' => $header,
            'footer' => $footer?->content ?? '',
            'final' => $final,
        ]);

        return $pdf->download('translated-section-'.$section->id.($final ? '-final' : '').'.pdf');
    }
}
