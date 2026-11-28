<?php

namespace App\Http\Middleware;

use App\Models\QuestionTranslation;
use App\Models\Translation;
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
    public function handle(Request $request, Closure $next, string $ability = 'view-drafts'): Response
    {
        $translationId = $request->route('translationId');

        if ($translationId) {
            $translation = Translation::find($translationId);
        } else {
            $questionTranslationId = $request->route('questionTranslationId') ?? $request->route('questionTranslation');
            if ($questionTranslationId instanceof QuestionTranslation) {
                $questionTranslationId = $questionTranslationId->id;
            }
            $translation = $questionTranslationId ? QuestionTranslation::find($questionTranslationId)?->translation : null;
        }

        if (! $translation) {
            abort(404, __('translation.translation_not_found'));
        }

        if (! $translation->delegation || $request->user()?->cannot($ability, $translation->delegation)) {
            abort(403, __('translation.unauthorized_translation'));
        }

        return $next($request);
    }
}
