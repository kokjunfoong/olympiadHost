<!-- resources/views/sections/create.blade.php -->

<x-app-layout>
    <x-slot name="header">
        <h2 class="text-gray-800 dark:text-gray-200 font-semibold text-xl leading-tight">
            {{ __('common.create_new_section') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <form method="POST" action="{{ route('sections.store') }}" class="w-full max-w-lg">
                @csrf

                <div class="mb-4">
                    <label for="title" class="font-semibold text-4xl text-gray-800 dark:text-gray-200 text-center mb-4">{{ __('common.title') }}</label>
                    <input id="title" type="text" name="title"
                        class="form-input w-full @error('title') border-red-500 @enderror" value="{{ old('title') }}"
                        required autofocus>
                    @error('title')
                        <p class="text-red-500 text-xs italic mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div class="mb-4">
                    <label for="description"
                        class="font-semibold text-4xl text-gray-800 dark:text-gray-200 text-center mb-4">{{ __('common.description') }}</label>
                    <textarea id="description" name="description"
                        class="form-textarea w-full @error('description') border-red-500 @enderror" rows="4" required>{{ old('description') }}</textarea>
                    @error('description')
                        <p class="text-red-500 text-xs italic mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div class="flex items-center justify-end">
                    <button type="submit"
                        class="bg-blue-500 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded focus:outline-none focus:shadow-outline">
                        {{ __('common.create_section') }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>
