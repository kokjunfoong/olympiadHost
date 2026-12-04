<?php

namespace App\Http\Middleware;

use App\Models\QuestionTranslation;
use App\Models\Section;
use App\Models\Translation;
use App\Support\CanonicalId;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves the translation a route works on and checks the user's grant on
 * the delegation that owns it: `check.translation.delegation:translate`.
 * The default ability, view-drafts, lets members of the delegation read.
 */
class CheckTranslationDelegation
{
    public function handle(Request $request, Closure $next, string $ability = 'view-drafts', ?string $mode = null): Response
    {
        $translationId = $request->route('translationId');

        if ($translationId !== null) {
            $translation = Translation::find(CanonicalId::orFail($translationId));
        } else {
            $questionTranslationId = $request->route('questionTranslationId') ?? $request->route('questionTranslation');
            if ($questionTranslationId instanceof QuestionTranslation) {
                $questionTranslationId = $questionTranslationId->id;
            }
            $translation = $questionTranslationId !== null ? QuestionTranslation::find(CanonicalId::orFail($questionTranslationId))?->translation : null;
        }

        if (! $translation) {
            abort(404, __('translation.translation_not_found'));
        }

        if ($mode === 'download' && $this->sharedSection($request, $translation)) {
            return $next($request);
        }

        if (! $translation->delegation || $request->user()?->cannot($ability, $translation->delegation)) {
            abort(403, __('translation.unauthorized_translation'));
        }

        return $next($request);
    }

    /**
     * Download mode only: the read-only PDF routes pass for a shared section (or the listing of a translation,
     * which the controller narrows to shared sections). Edit routes never use this mode.
     */
    private function sharedSection(Request $request, Translation $translation): bool
    {
        $sectionId = $request->route('sectionId');
        if ($sectionId !== null) {
            $sectionId = CanonicalId::parse($sectionId);

            return $sectionId !== null && $this->sharedAndFinal($sectionId, $translation);
        }
        $qt = $request->route('questionTranslationId');
        if ($qt !== null) {
            $qtId = CanonicalId::parse($qt);
            $sectionId = $qtId !== null ? QuestionTranslation::find($qtId)?->question?->section_id : null;

            return $sectionId !== null && $this->sharedAndFinal((int) $sectionId, $translation);
        }

        return $request->route()?->getName() === 'downloads.sectionsTranslated'
            && Section::where('is_shared', true)->whereIn('id', $translation->finalisations()->select('section_id'))->exists();
    }

    /** Another delegation sees a translation of a shared section only once that translation is finalised for it. */
    private function sharedAndFinal(int $sectionId, Translation $translation): bool
    {
        return Section::whereKey($sectionId)->where('is_shared', true)->exists() && $translation->isFinal($sectionId);
    }
}
