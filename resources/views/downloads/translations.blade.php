<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="__('common.download_examination_papers')" />
    </x-slot>

    <div class="py-12">
        <h2 class="font-semibold text-4xl text-gray-800 dark:text-gray-200 text-center mb-4">
            {{ __('common.select_language') }}
         <x-help key="downloads.select_language" /></h2>
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <!-- Display Translations Table -->
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg dark:bg-gray-800 dark:text-gray-200">
                @if ($translations->count() > 0)
                    <div class="p-6 bg-white border-b border-gray-200 overflow-x-auto dark:bg-gray-800 dark:border-gray-700 dark:text-gray-200">
                        <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                            <!-- Table header -->
                            <thead class="bg-gray-50 dark:bg-gray-700">
                                <tr>
                                    <th
                                        class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider dark:text-gray-400">
                                        {{ __('common.delegation_name') }}</th>
                                    <th
                                        class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider dark:text-gray-400">
                                        {{ __('common.language') }}</th>
                                    <th
                                        class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider dark:text-gray-400">
                                        {{ __('common.actions') }}</th>
                                </tr>
                            </thead>
                            <!-- Table body -->
                            <tbody class="bg-white divide-y divide-gray-200 dark:bg-gray-800 dark:divide-gray-700 dark:text-gray-200">
                                <tr>
                                    <td class="px-6 py-4 whitespace-nowrap">{{ __('common.original_sections') }}
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-gray-900 dark:text-gray-200">{{ __('common.untranslated') }}</td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <!-- Buttons for actions -->
                                        <x-button variant="primary" href="{{ route('downloads.sectionsUntranslated') }}">{{ __('common.view_sections') }}</x-button> <x-help key="downloads.untranslated" />
                                    </td>
                                </tr>
                                @foreach ($translations as $translation)
                                    <tr>
                                        <td class="px-6 py-4 whitespace-nowrap">{{ $translation->delegation->label }}
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-gray-900 dark:text-gray-200">{{ $translation->language }}</td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <!-- Buttons for actions -->
                                            <a href="{{ route('downloads.sectionsTranslated', ['translationId' => $translation->id]) }}"
                                                class="bg-blue-600 hover:bg-blue-700 text-white font-semibold py-2 px-4 rounded-lg">{{ __('common.view_sections') }}</a> <x-help key="downloads.translated" />
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <p class="p-6 bg-white border-b border-gray-200 text-center dark:bg-gray-800 dark:border-gray-700 dark:text-gray-200">{{ __('common.no_translations_found') }}</p>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
