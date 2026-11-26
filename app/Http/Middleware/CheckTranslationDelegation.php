<?php

namespace App\Http\Middleware;

use Closure;
use App\Models\Translation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class CheckTranslationDelegation
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (Auth::check() && (Auth::user()->role_id == 1 || Auth::user()->role_id == 2)) {
            return $next($request);  // Allow the request to proceed
        }

        // Get the translationId from route parameters
        $translationId = $request->route('translationId');

        if (!$translationId) {
            // If there's no translationId, try with questionTranslationId if needed
            $questionTranslationId = $request->route('questionTranslationId');
            if ($questionTranslationId) {
                $translation = \App\Models\QuestionTranslation::find($questionTranslationId)?->translation;
            }
        } else {
            // Query the translation
            $translation = Translation::find($translationId);
        }

        // If the translation is not found, abort
        if (!$translation) {
            abort(404, 'Translation not found');
        }

        // Query the delegation name associated with this translation
        $delegation = $translation->delegation;

        // Compare the delegation name with the user's team
        if (strtoupper($user->team) !== strtoupper($delegation->name)) {
            abort(403, 'Unauthorized access to this translation');
        }

        return $next($request);
    }
}

