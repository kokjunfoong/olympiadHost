<?php

namespace App\Http\Controllers;

use App\Models\FrontPageTranslation;
use App\Models\SectionFrontPage;
use App\Models\Translation;
use App\Support\RichText;
use Illuminate\Http\Request;

class FrontPageTranslationController extends Controller
{
    public function edit($translationId, $sectionId, $pageId)
    {
        [$translation, $page] = $this->resolve($translationId, $sectionId, $pageId);
        $mine = FrontPageTranslation::where(['translation_id' => $translation->id, 'front_page_id' => $page->id])->first();
        $isFinal = $translation->isFinal($page->section_id);

        return view('translations.front-page', compact('translation', 'page', 'mine', 'isFinal'));
    }

    public function update(Request $request, $translationId, $sectionId, $pageId)
    {
        [$translation, $page] = $this->resolve($translationId, $sectionId, $pageId);
        abort_if($translation->isFinal($page->section_id), 403, __('translation.final_reopen_to_change'));
        $data = $request->validate(['title' => 'required|string|max:255', 'content' => 'nullable|string']);
        FrontPageTranslation::updateOrCreate(
            ['translation_id' => $translation->id, 'front_page_id' => $page->id],
            ['title' => $data['title'], 'content' => RichText::clean($data['content'] ?? '')]
        );

        return redirect()->route('translations.frontPage', [$translation->id, $page->section_id, $page->id])->with('success', __('translation.front_page_saved'));
    }

    /** @return array{0: Translation, 1: SectionFrontPage} */
    private function resolve($translationId, $sectionId, $pageId): array
    {
        $translation = Translation::findOrFail($translationId);
        $page = SectionFrontPage::where('section_id', $sectionId)->findOrFail($pageId);

        return [$translation, $page];
    }
}
