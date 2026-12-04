<x-app-layout>

    <x-slot name="header">
        <x-page-header :title="__('common.heading_translations_for_section', ['language' => $translation->language_label, 'section' => $section->title])" />
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <livewire:translation-question-list :translation="$translation" :section="$section" />
        </div>
    </div>
</x-app-layout>
