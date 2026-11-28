<!-- resources/views/questions/create.blade.php -->

<x-app-layout>
    <x-slot name="header">
        <h2 class="text-gray-800 dark:text-gray-200 font-semibold text-xl text-gray-800 leading-tight">
            Create New Question for {{ $section->title }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
        <form method="POST" action="{{ route('questions.store', ['section' => $section->id]) }}" class="w-full max-w-lg">
                @csrf

                <input type="hidden" name="section_id" value="{{ $section->id }}">

                <div class="mb-4">
                    <label for="title" class="font-semibold text-4xl text-gray-800 dark:text-gray-200 text-center mb-4">{{ __('questions.title') }}</label> <x-help key="questions.new_title" />
                    <input id="title" type="text" name="title" class="form-input w-full @error('title') border-red-500 @enderror" value="{{ old('title') }}" required autofocus>
                    @error('title')
                        <p class="text-red-500 text-xs italic mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div class="mb-4">
                    <label for="description" class="font-semibold text-4xl text-gray-800 dark:text-gray-200 text-center mb-4">{{ __('questions.description') }}</label> <x-help key="questions.new_description" />
                    <textarea id="description" name="description" class="form-textarea w-full @error('description') border-red-500 @enderror" rows="4" required>{{ old('description') }}</textarea>
                    @error('description')
                        <p class="text-red-500 text-xs italic mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div class="flex items-center justify-end">
                    <button type="submit" class="bg-blue-500 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded focus:outline-none focus:shadow-outline">
                        {{ __('questions.create_question') }}
                    </button>
                </div>
            </form>        
        </div>
    </div>
</x-app-layout>
