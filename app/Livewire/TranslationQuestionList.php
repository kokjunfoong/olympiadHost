<?php

namespace App\Livewire;

use App\Models\FrontPageTranslation;
use App\Models\Question;
use App\Models\QuestionTranslation;
use Illuminate\Support\Facades\Redirect;
use Livewire\Component;

class TranslationQuestionList extends Component
{
    public $translation;

    public $section;

    public $questions;

    public $questionTranslations;

    public function mount($translation, $section)
    {
        $this->translation = $translation;
        $this->section = $section;
        $this->loadQuestions();
        $this->loadQuestionTranslations();
    }

    public function loadQuestions()
    {
        // Retrieve questions for the given section
        $this->questions = $this->section->questions()->get();
    }

    public function loadQuestionTranslations()
    {
        // Retrieve question translations for the specific section and translation
        $this->questionTranslations = QuestionTranslation::whereHas('question', function ($query) {
            $query->where('section_id', $this->section->id);
        })->where('translation_id', $this->translation->id)->get();
    }

    public function render()
    {
        $user = auth()->user();
        $ids = collect($this->questionTranslations)->pluck('id')->map(fn ($id) => (int) $id)->all();

        return view('livewire.translation-question-list', [
            'isFinal' => $this->translation->isFinal($this->section->id),
            'frontPages' => $this->section->frontPages,
            'translatedPageIds' => FrontPageTranslation::where('translation_id', $this->translation->id)->pluck('front_page_id')->map(fn ($id) => (int) $id)->all(),
            'canReopen' => $user->isGloballyGranted('manage-exam') || $user->hasBundleOn('leader', $this->translation->delegation_id),
            'outdatedIds' => $ids === [] ? [] : QuestionTranslation::query()->whereIn('id', $ids)->outdated()->pluck('id')->map(fn ($id) => (int) $id)->all(),
        ]);
    }

    /** The question id comes from the client: refuse one outside this list's section, so its finality check is the right one. */
    private function assertQuestionInSection($questionId): void
    {
        abort_unless(Question::whereKey($questionId)->where('section_id', $this->section->id)->exists(), 404);
    }

    public function createTranslation($questionId)
    {
        $this->authorize('translate', $this->translation->delegation);
        $this->assertQuestionInSection($questionId);
        abort_if($this->translation->isFinal($this->section->id), 403, __('translation.final_reopen_to_change'));
        // Logic to create a new translation for the given question
        $translation = new QuestionTranslation;
        $translation->question_id = $questionId;
        $translation->translation_id = $this->translation->id;
        // You may need to adjust this depending on your actual implementation
        $translation->content = ''; // Set default content or leave empty
        $translation->source_log_id = QuestionTranslation::latestSourceLogId((int) $questionId);
        $translation->save();

        // Optional: You can emit an event or update any necessary data
        return Redirect::route('translations.questions', [
            'translationId' => $this->translation->id,
            'sectionId' => $this->section->id,
        ])->with('success', __('translation.translation_created_successfully'));
    }

    public function deleteTranslation($questionId)
    {
        $this->authorize('translate', $this->translation->delegation);
        $this->assertQuestionInSection($questionId);
        abort_if($this->translation->isFinal($this->section->id), 403, __('translation.final_reopen_to_change'));
        // Find the question translation to delete
        $translation = QuestionTranslation::where('question_id', $questionId)
            ->where('translation_id', $this->translation->id)
            ->first();

        if ($translation) {
            // Delete the question translation
            $translation->delete();

            // Optional: You can emit an event or update any necessary data
            return Redirect::route('translations.questions', [
                'translationId' => $this->translation->id,
                'sectionId' => $this->section->id,
            ])->with('success', __('translation.translation_deleted_successfully_2'));
        }
    }

    public function updateTranslation($questionId)
    {
        $this->authorize('translate', $this->translation->delegation);
        $this->assertQuestionInSection($questionId);
        // Find the question translation for the given question ID and current translation ID
        $questionTranslation = QuestionTranslation::where('question_id', $questionId)
            ->where('translation_id', $this->translation->id)
            ->first();

        if ($questionTranslation) {
            // Generate the URL for the editor route
            $url = route('question-translation.editor', ['questionTranslation' => $questionTranslation->id]);

            // Redirect the user to the editor route
            return redirect()->to($url);
        }

        // If the question translation does not exist, handle the error accordingly
        // ...
    }
}
