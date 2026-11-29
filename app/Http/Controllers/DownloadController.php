<?php

namespace App\Http\Controllers;

use App\Models\Section;
use App\Models\Translation;
use App\Models\TranslationFinalisation;

class DownloadController extends Controller
{
    public function sectionsTranslated($translationId)
    {
        $translation = Translation::findOrFail($translationId);
        $user = auth()->user();
        $sections = Section::query()->where(fn ($q) => $q
            ->where(fn ($own) => $own->forDelegation($translation->delegation_id)->visibleTo($user))
            ->orWhere(fn ($shared) => $shared->where('is_shared', true)
                ->whereIn('id', TranslationFinalisation::where('translation_id', $translation->id)->select('section_id'))))
            ->get();

        return view('downloads.sections', compact('sections', 'translation'));
    }

    public function sectionsUntranslated()
    {
        $sections = Section::downloadableBy(auth()->user())->with('ownerDelegation')->get();

        return view('downloads.sectionsUntranslated', compact('sections'));
    }

    public function translations()
    {
        $translations = Translation::downloadableBy(auth()->user())->with('delegation')->get();

        return view('downloads.translations', compact('translations'));
    }
}
