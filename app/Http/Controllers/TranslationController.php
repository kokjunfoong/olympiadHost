<?php

namespace App\Http\Controllers;

use App\Ai\Contracts\AiClient;
use App\Ai\Exceptions\AiException;
use App\Ai\Exceptions\ModelNotApproved;
use App\Ai\Limits\FeatureLimits;
use App\Ai\ModelAllowlist;
use App\Ai\Prompts;
use App\Models\Question;
use App\Models\QuestionTranslation;
use App\Models\Section;
use App\Models\Translation;
use App\Support\Audit;
use App\Support\RichText;
use App\Support\TranslationPdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class TranslationController extends Controller
{
    public function __construct(protected AiClient $ai, protected ModelAllowlist $allowlist, protected FeatureLimits $limits) {}

    public function aiTranslation(Request $request, $questionTranslationId)
    {
        $questionTranslation = QuestionTranslation::findOrFail($questionTranslationId);
        if ($questionTranslation->isFinal()) {
            return $this->aiBack($questionTranslation, __('translation.final_reopen_to_change'));
        }

        // Fetch the question and translation
        $question = $questionTranslation->question;
        $translation = $questionTranslation->translation;

        $originalContent = $question->content; // Assume 'content' is the field with the question text
        $originalTranslation = $questionTranslation->content;

        // Fetch the target language from the translation model
        $language = $translation->language; // Ensure this attribute is available and correct

        try {
            $translationChoice = $this->allowlist->resolve('translation', $request->input('translation_choice'));
            $critiqueChoice = $this->allowlist->resolve('critique', $request->input('critique_choice'));
        } catch (ModelNotApproved $e) {
            return $this->aiBack($questionTranslation, $e->getMessage());
        }

        if (! $this->ai->available('translation')) {
            return $this->aiBack($questionTranslation, 'AI translation is not enabled.');
        }
        $user = $request->user();
        $newTranslation = '';
        try {
            [$system, $prompt] = Prompts::translate($originalContent, $language);
            $refusal = $this->limits->guarded($user, 'translation', fn () => $this->limits->refusal($user, 'translation'), function () use (&$newTranslation, $system, $prompt, $translationChoice) {
                $newTranslation = $this->ai->text('translation', $system, $prompt, $translationChoice)->text;
            });
        } catch (AiException) {
            return $this->aiBack($questionTranslation, 'The AI translation service is unavailable. Please try again later.');
        }
        if ($refusal) {
            return $this->aiBack($questionTranslation, $refusal);
        }

        $comparisons = __('translation.critique_unavailable');
        if ($this->ai->available('critique')) {
            try {
                [$system, $prompt] = Prompts::critique($originalContent, $originalTranslation, $newTranslation);
                $refusal = $this->limits->guarded($user, 'critique', fn () => $this->limits->refusal($user, 'critique'), function () use (&$comparisons, $system, $prompt, $critiqueChoice) {
                    $comparisons = $this->ai->text('critique', $system, $prompt, $critiqueChoice)->text;
                });
                if ($refusal) {
                    $comparisons = $refusal.' The translation above is still usable.';
                }
            } catch (AiException) {
                $comparisons = __('translation.critique_failed');
            }
        }

        // Pass the data to the new view
        return view('translations.comparison', [
            'originalContent' => $originalContent,
            'originalTranslation' => $originalTranslation,
            'newTranslation' => $newTranslation,
            'comparisons' => $comparisons,
            'questionTranslation' => $questionTranslation,
        ]);
    }

    private function aiBack(QuestionTranslation $questionTranslation, string $message)
    {
        return redirect()->route('question-translation.editor', ['questionTranslation' => $questionTranslation->id])
            ->with('error', $message);
    }

    /**
     * Display a listing of the translations.
     *
     * @return Response
     */
    public function index()
    {
        $translations = Translation::visibleTo(auth()->user())->get();

        return view('translations.index', compact('translations'));
    }

    /**
     * Show the form for creating a new translation.
     *
     * @return Response
     */
    public function create()
    {
        return view('translations.create');
    }

    public function section($translationId)
    {
        $translation = Translation::findOrFail($translationId)->language;

        return view('translations.section', ['translationId' => $translationId, 'translation' => $translation]);
    }

    public function showQuestions($translationId, $sectionId)
    {
        $translation = Translation::findOrFail($translationId);
        $section = Section::findOrFail($sectionId);

        return view('translations.questions', compact('translation', 'section'));
    }

    /**
     * Display the specified translation.
     *
     * @return Response
     */
    public function show(Translation $translation)
    {
        return view('translations.show', compact('translation'));
    }

    public function edit(Translation $translation)
    {
        return view('translations.edit', compact('translation'));
    }

    public function update(Request $request, Translation $translation)
    {
        $validatedData = $request->validate([
            'value' => 'required|string',
        ]);

        $translation->update($validatedData);

        return redirect()->route('translations.index')->with('success', __('translation.translation_updated_successfully'));
    }

    public function destroy(Translation $translation)
    {
        $translation->delete();

        return redirect()->route('translations.index')->with('success', __('translation.translation_deleted_successfully'));
    }

    public function editor(QuestionTranslation $questionTranslation)
    {
        return view('translations.editor', compact('questionTranslation'));
    }

    public function updateTranslation(Request $request, $QuestionTranslationId)
    {
        // Find Question Translation
        $questionTranslation = QuestionTranslation::findOrFail($QuestionTranslationId);
        abort_if($questionTranslation->isFinal(), 403, __('translation.final_reopen_to_change'));

        // Retrieve the content from the request
        $data = $request->validate(['content' => 'nullable|string', 'title' => 'nullable|string|max:255']);
        $content = $data['content'] ?? '';
        $title = trim(strip_tags((string) ($data['title'] ?? '')));

        // Update the content for the selected question
        $questionTranslation->update([
            'content' => RichText::clean($content),
        ] + ($request->has('title') ? ['title' => $title === '' ? null : $title] : []));

        return redirect()->route('question-translation.editor', [
            'questionTranslation' => $questionTranslation,
        ])->with('success', __('translation.content_updated_successfully'));
    }

    public function finalise(Request $request, $translationId, $sectionId = null)
    {
        $translation = Translation::findOrFail($translationId);
        $sections = $sectionId ? [Section::findOrFail($sectionId)] : Section::forDelegation($translation->delegation_id)->get()->all();

        foreach ($sections as $section) {
            if ($translation->finalise($section->id, $request->user())) {
                Audit::record('translation.finalise', 'translation', $translation->id, $translation->delegation_id, ['final' => false], ['final' => true, 'section_id' => $section->id]);
            }
            TranslationPdf::refreshSection($translation, $section->id);
        }

        return $this->backToSections($translation, $sectionId, __('translation.marked_final'));
    }

    /** The host, or the delegation's leader, may reopen: examiners and translators may not. */
    public function reopen(Request $request, $translationId, $sectionId = null)
    {
        $translation = Translation::findOrFail($translationId);
        $user = $request->user();
        abort_unless($user->isGloballyGranted('manage-exam') || $user->hasBundleOn('leader', $translation->delegation_id), 403, __('translation.only_host_or_leader_reopen'));

        $sections = $sectionId ? [Section::findOrFail($sectionId)] : Section::forDelegation($translation->delegation_id)->get()->all();
        foreach ($sections as $section) {
            if ($translation->reopen($section->id)) {
                Audit::record('translation.reopen', 'translation', $translation->id, $translation->delegation_id, ['final' => true], ['final' => false, 'section_id' => $section->id], $request->string('reason')->limit(250)->toString() ?: null);
            }
            TranslationPdf::forget($translation, $section->id);
        }

        return $this->backToSections($translation, $sectionId, __('translation.reopened'));
    }

    private function backToSections(Translation $translation, $sectionId, string $message)
    {
        $route = $sectionId
            ? redirect()->route('translations.questions', [$translation->id, $sectionId])
            : redirect()->route('translation.sections', $translation->id);

        return $route->with('success', $message);
    }
}
