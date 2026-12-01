<?php

namespace App\Livewire;

use App\Models\Section;
use App\Models\Translation;
use Livewire\Component;

class TranslationSections extends Component
{
    public $translationId;

    public $translation;

    public $sections;

    public function mount($translationId)
    {
        $this->translationId = $translationId;
        $this->translation = Translation::findOrFail($translationId);
        $this->loadSections();
    }

    public function loadSections()
    {
        // Load all sections
        $this->sections = Section::forDelegation($this->translation->delegation_id)->visibleTo(auth()->user())->get();
    }

    public function render()
    {
        $user = auth()->user();

        return view('livewire.translation-sections', [
            'finalIds' => $this->translation->finalSectionIds(),
            'canReopen' => $user->isGloballyGranted('manage-exam') || $user->hasBundleOn('leader', $this->translation->delegation_id),
        ]);
    }
}
