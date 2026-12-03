<?php

namespace App\Livewire;

use App\Models\GlossaryTerm;
use App\Models\QuestionTranslation;
use Livewire\Component;

class TranslationEditor extends Component
{
    /** @var QuestionTranslation */
    public $questionTranslation;

    public $language;

    public $question;

    public $sectionName;

    public $isFinal = false;

    public function mount(QuestionTranslation $questionTranslation)
    {
        $this->questionTranslation = $questionTranslation;
        $this->language = $questionTranslation->translation->language;
        $this->question = $questionTranslation->question;
        $this->sectionName = $questionTranslation->question->section->title;
        $this->isFinal = $questionTranslation->isFinal();
    }

    public function render()
    {
        /** @var QuestionTranslation $questionTranslation */
        $questionTranslation = $this->questionTranslation;
        $translation = $questionTranslation->translation;
        $delegationId = $translation->delegation_id;
        $question = $questionTranslation->question;

        return view('livewire.translation-editor', [
            'outdated' => $this->questionTranslation->isOutdated(),
            'glossary' => GlossaryTerm::matches(
                (string) $translation->language,
                $delegationId === null ? null : (int) $delegationId,
                GlossaryTerm::plainText((string) $question->title, (string) $question->content),
            ),
        ]);
    }
}
