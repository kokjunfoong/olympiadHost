<x-app-layout>

    <x-slot name="header">
        <x-page-header :title="__('translation.create_new_translation')" />
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <livewire:create-translation-form />
        </div>
    </div>
</x-app-layout>
