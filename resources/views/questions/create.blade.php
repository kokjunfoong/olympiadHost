<!-- resources/views/questions/create.blade.php -->

<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="__('common.heading_create_question_for', ['section' => $section->title])" />
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <form method="POST" action="{{ route('questions.store', ['section' => $section->id]) }}" class="w-full max-w-lg">
                @csrf

                <input type="hidden" name="section_id" value="{{ $section->id }}">

                <div class="mb-4">
                    <label for="title" class="block mb-1 text-sm font-semibold text-gray-700 dark:text-gray-200">{{ __('questions.title') }}</label> <x-help key="questions.new_title" />
                    <input id="title" type="text" name="title" class="form-input w-full @error('title') border-red-500 @enderror" value="{{ old('title') }}" required autofocus>
                    @error('title')
                        <p class="mt-1 text-sm font-medium text-red-700 dark:text-red-300">{{ $message }}</p>
                    @enderror
                </div>

                <div class="mb-4">
                    <label for="description" class="block mb-1 text-sm font-semibold text-gray-700 dark:text-gray-200">{{ __('questions.description') }}</label> <x-help key="questions.new_description" />
                    <textarea id="description" name="description" class="form-textarea w-full @error('description') border-red-500 @enderror" rows="4" required>{{ old('description') }}</textarea>
                    @error('description')
                        <p class="mt-1 text-sm font-medium text-red-700 dark:text-red-300">{{ $message }}</p>
                    @enderror
                </div>

                <div class="mb-4">
                    <label for="max_marks" class="block mb-1 text-sm font-semibold text-gray-700 dark:text-gray-200">{{ __('questions.maximum_marks') }}</label> <x-help key="questions.max_marks" />
                    <input id="max_marks" type="number" name="max_marks" step="0.5" min="0.5" max="1000" class="form-input w-32 @error('max_marks') border-red-500 @enderror" value="{{ old('max_marks') }}" required>
                    @error('max_marks')
                        <p class="mt-1 text-sm font-medium text-red-700 dark:text-red-300">{{ $message }}</p>
                    @enderror
                </div>

                <div class="flex items-center justify-end">
                    <x-button variant="primary" type="submit">
                        {{ __('questions.create_question') }}
                    </x-button>
                </div>
            </form>        
        </div>
    </div>
</x-app-layout>
