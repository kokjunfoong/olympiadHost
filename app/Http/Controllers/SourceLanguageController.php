<?php

namespace App\Http\Controllers;

use App\Support\SourceLanguage;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class SourceLanguageController extends Controller
{
    public function edit()
    {
        abort_unless(auth()->user()?->isHost(), 403);

        return view('settings.source-language', [
            'language' => SourceLanguage::current(),
            'locked' => SourceLanguage::locked(),
        ]);
    }

    public function update(Request $request)
    {
        abort_unless(auth()->user()?->isHost(), 403);
        if (SourceLanguage::locked()) {
            throw ValidationException::withMessages([
                'language' => __('settings.source_language_locked'),
            ]);
        }

        $data = $request->validate([
            'language' => ['required', 'string', 'max:255', 'regex:/^[^\r\n\x00]+$/u'],
        ], [
            'language.required' => __('settings.source_language_invalid'),
            'language.max' => __('settings.source_language_invalid'),
            'language.regex' => __('settings.source_language_invalid'),
        ]);
        try {
            SourceLanguage::change($data['language']);
        } catch (\InvalidArgumentException) {
            throw ValidationException::withMessages(['language' => __('settings.source_language_invalid')]);
        } catch (\RuntimeException) {
            throw ValidationException::withMessages([
                'language' => __('settings.source_language_locked'),
            ]);
        }

        return redirect()->route('settings.source-language')->with('success', __('settings.source_language_saved'));
    }
}
