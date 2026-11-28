<?php

namespace App\Http\Controllers;

use App\Models\Section;
use App\Models\Translation;

class DownloadController extends Controller
{
    public function sectionsTranslated($translationId)
    {
        $translation = Translation::findOrFail($translationId);
        $sections = Section::forDelegation($translation->delegation_id)->visibleTo(auth()->user())->get();

        return view('downloads.sections', compact('sections', 'translation'));
    }

    public function sectionsUntranslated()
    {
        $sections = Section::visibleTo(auth()->user())->get();

        return view('downloads.sectionsUntranslated', compact('sections'));
    }

    public function translations()
    {
        $translations = Translation::visibleTo(auth()->user())->get();

        return view('downloads.translations', compact('translations'));
    }
}
