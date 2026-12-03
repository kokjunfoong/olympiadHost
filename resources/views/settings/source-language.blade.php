<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="__('settings.source_language')" />
    </x-slot>

    <div class="py-12">
        <div class="max-w-xl mx-auto px-4 sm:px-6 lg:px-8">
            <p class="mb-4 text-sm text-gray-600 dark:text-gray-300">{{ __('settings.source_language_help') }}</p>
            @if ($locked)
                <p class="mb-4" role="status">{{ __('settings.source_language_locked') }}</p>
                <p class="text-gray-900 dark:text-gray-100">{{ $language }}</p>
            @else
                <form method="POST" action="{{ route('settings.source-language.update') }}">
                    @csrf
                    @method('PUT')
                    <label for="source-language" class="block text-sm font-medium text-gray-700 dark:text-gray-200">{{ __('settings.source_language') }}</label>
                    <input id="source-language" name="language" type="text" value="{{ old('language', $language) }}" maxlength="255" required class="mt-1 block w-full rounded border-gray-300 dark:border-gray-600 dark:bg-gray-800">
                    @error('language')
                        <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
                    @enderror
                    <x-button variant="success" type="submit" class="mt-4">{{ __('settings.save') }}</x-button>
                </form>
            @endif
        </div>
    </div>
</x-app-layout>
