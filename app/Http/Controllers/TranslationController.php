<?php

namespace App\Http\Controllers;

use App\Ai\Contracts\AiClient;
use App\Ai\Exceptions\AiException;
use App\Ai\Exceptions\ModelNotApproved;
use App\Ai\FailureMessage;
use App\Ai\Limits\FeatureLimits;
use App\Ai\ModelAllowlist;
use App\Ai\Prompts;
use App\Models\GlossaryTerm;
use App\Models\Question;
use App\Models\QuestionTranslation;
use App\Models\Section;
use App\Models\Translation;
use App\Support\Audit;
use App\Support\RichText;
use App\Support\SourceLanguage;
use App\Support\TranslationPdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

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
            return $this->aiBack($questionTranslation, __('translation.ai_not_enabled'));
        }
        $user = $request->user();
        $newTranslation = '';
        try {
            [$system, $prompt] = Prompts::translate((string) $originalContent, (string) $language, GlossaryTerm::promptPairsFor($questionTranslation));
            $refusal = $this->limits->guarded($user, 'translation', fn () => $this->limits->refusal($user, 'translation'), function () use (&$newTranslation, $system, $prompt, $translationChoice) {
                $newTranslation = $this->ai->text('translation', $system, $prompt, $translationChoice)->text;
            }, $this->ai->usesOwnKey('translation', $translationChoice));
        } catch (AiException $e) {
            return $this->aiBack($questionTranslation, FailureMessage::for($e));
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
                }, $this->ai->usesOwnKey('critique', $critiqueChoice));
                if ($refusal) {
                    $comparisons = $refusal.' '.__('translation.critique_still_usable');
                }
            } catch (AiException $e) {
                $comparisons = FailureMessage::for($e).' '.__('translation.critique_still_usable');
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
     * @return View
     */
    public function index()
    {
        $translations = Translation::visibleTo(auth()->user())->get();
        $counts = $translations->isEmpty() ? collect() : QuestionTranslation::query()
            ->whereIn('translation_id', $translations->modelKeys())
            ->outdated()
            ->groupBy('translation_id')
            ->selectRaw('translation_id, count(*) as outdated_count')
            ->pluck('outdated_count', 'translation_id');
        foreach ($translations as $translation) {
            $translation->setAttribute('outdated_count', (int) ($counts[$translation->id] ?? 0));
        }

        return view('translations.index', compact('translations'));
    }

    /**
     * Show the form for creating a new translation.
     *
     * @return View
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

        // base_updated_at is QuestionTranslation::versionToken(). A missing token is refused so an old client cannot skip the check.
        $refusal = $this->versionRefusal($request, $questionTranslation);
        if ($refusal) {
            return $refusal;
        }

        $content = $data['content'] ?? '';
        $title = trim((string) ($data['title'] ?? ''));
        $confirm = $request->input('confirm_overwrite');
        $overwrite = is_scalar($confirm) && filter_var($confirm, FILTER_VALIDATE_BOOLEAN);

        // The form sends the English version it showed. A forged id cannot choose another question's log.
        // One UPDATE matches the token and increments it. A second save in the same second changes 0 rows.
        $values = [
            'content' => RichText::clean($content),
            'updated_at' => now(),
            'save_version' => DB::raw('save_version + 1'),
            'source_log_id' => QuestionTranslation::acceptedSourceLogId((int) $questionTranslation->question_id, $request->input('source_log_id')),
        ];
        if ($request->has('title')) {
            $values['title'] = $title === '' ? null : $title;
        }

        // Overwrite is the answer to a conflict: it only counts when the stored version really moved past the
        // base the form was opened on, and then it replaces whatever version is stored when this request runs
        // (a save made after the conflict screen is overwritten too). Without a conflict the normal check applies.
        $base = (int) $request->input('base_updated_at');
        $expected = $overwrite && (int) $questionTranslation->save_version !== $base ? (int) $questionTranslation->save_version : $base;
        $sectionId = (int) $questionTranslation->question->section_id;
        $query = DB::table('question_translations')->where('id', $questionTranslation->id)
            ->where('save_version', $expected)
            // A finalisation that lands between the isFinal() check above and this write stops it.
            ->whereNotExists(fn ($q) => $q->from('translation_finalisations')
                ->where('translation_id', $questionTranslation->translation_id)
                ->where('section_id', $sectionId));
        if ($query->update($values) === 0) {
            $questionTranslation->refresh();

            return redirect()->route('question-translation.editor', ['questionTranslation' => $questionTranslation->id])
                ->withInput()
                ->with('error', __('translation.overwrite_conflict'))
                ->with('translation_conflict', [
                    'title' => (string) ($questionTranslation->title ?? ''),
                    'content' => (string) $questionTranslation->content,
                ]);
        }

        return redirect()->route('question-translation.editor', [
            'questionTranslation' => $questionTranslation,
        ])->with('success', __('translation.content_updated_successfully'));
    }

    public function markChecked($questionTranslationId)
    {
        $questionTranslation = QuestionTranslation::findOrFail($questionTranslationId);
        $delegation = $questionTranslation->translation?->delegation;
        abort_if($delegation === null, 404);
        $this->authorize('translate', $delegation);
        abort_if($questionTranslation->isFinal(), 403, __('translation.final_reopen_to_change'));
        $questionTranslation->stampSource();

        return redirect()->back()->with('success', __('translation.marked_checked', ['source' => SourceLanguage::current()]));
    }

    private function versionRefusal(Request $request, QuestionTranslation $questionTranslation)
    {
        $token = $request->input('base_updated_at');
        if (! is_string($token) || ! preg_match('/^\d{1,10}$/', $token)) {
            return redirect()->route('question-translation.editor', ['questionTranslation' => $questionTranslation->id])
                ->with('error', __('translation.version_token_required'));
        }

        return null;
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
