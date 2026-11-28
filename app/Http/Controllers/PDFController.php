<?php

namespace App\Http\Controllers;

use App\Models\Addition;
use App\Models\Question;
use App\Models\QuestionTranslation;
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
        $section = Section::with('questions')->findOrFail($sectionId);

        $header = Addition::where('type', 'header')->first();
        $footer = Addition::where('type', 'footer')->first();

        // Character-based pagination
        $maxCharsPerPage = 3000;
        $currentCharCount = 0;
        $pages = [];
        $currentPageQuestions = [];

        foreach ($section->questions as $question) {
            $questionLength = strlen(strip_tags($question->content));

            if ($currentCharCount + $questionLength > $maxCharsPerPage) {
                $pages[] = view('pdf_layouts.untranslated-section-page', [
                    'section' => $section,
                    'questions' => collect($currentPageQuestions),
                ])->render();

                $currentCharCount = 0;
                $currentPageQuestions = [];
            }

            $currentPageQuestions[] = $question;
            $currentCharCount += $questionLength;
        }

        if (! empty($currentPageQuestions)) {
            $pages[] = view('pdf_layouts.untranslated-section-page', [
                'section' => $section,
                'questions' => collect($currentPageQuestions),
            ])->render();
        }

        $pdf = Pdf::loadView('pdf_layouts.untranslated-section-wrapper', [
            'pages' => $pages,
            'header' => $header, // Pass the full object now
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

        // Character-based pagination
        $maxCharsPerPage = 3000;
        $currentCharCount = 0;
        $pages = [];
        $currentPageQuestions = [];

        foreach ($questionTranslations as $questionTranslation) {
            $question = $questionTranslation->question;
            $questionLength = strlen(strip_tags($questionTranslation->content));

            if ($currentCharCount + $questionLength > $maxCharsPerPage) {
                $pages[] = view('pdf_layouts.translated-section-page', [
                    'section' => $section,
                    'questions' => collect($currentPageQuestions),
                ])->render();

                $currentCharCount = 0;
                $currentPageQuestions = [];
            }

            $currentPageQuestions[] = $questionTranslation;
            $currentCharCount += $questionLength;
        }

        if (! empty($currentPageQuestions)) {
            $pages[] = view('pdf_layouts.translated-section-page', [
                'section' => $section,
                'questions' => collect($currentPageQuestions),
            ])->render();
        }

        $pdf = Pdf::loadView('pdf_layouts.translated-section-wrapper', [
            'pages' => $pages,
            'header' => $header, // Pass the full object now
            'footer' => $footer?->content ?? '',
            'final' => $final,
        ]);

        return $pdf->download('translated-section-'.$section->id.($final ? '-final' : '').'.pdf');
    }
}
