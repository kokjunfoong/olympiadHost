<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="__('translation.translations')" />
    </x-slot>

    <div class="py-12">

        <h2 class="font-semibold text-4xl text-gray-800 dark:text-gray-200 text-center mb-4">
            {{ __('translation.translations') }}
        </h2>
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <!-- Display Translations Table -->
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg dark:bg-gray-800 dark:text-gray-200">
                <div class="p-6 bg-white border-b border-gray-200 overflow-x-auto dark:bg-gray-800 dark:border-gray-700 dark:text-gray-200 scroll-cue">
                    <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                        <!-- Table header -->
                        <thead class="bg-gray-50 dark:bg-gray-700">
                            <tr>
                                <th
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider dark:text-gray-400">
                                    {{ __('translation.delegation_name') }} <x-help key="translation.delegation" /></th>
                                <th
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider dark:text-gray-400">
                                    {{ __('translation.language') }}</th>
                                <th
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider dark:text-gray-400">
                                    {{ __('translation.actions') }}</th>
                            </tr>
                        </thead>
                        <!-- Table body -->
                        <tbody class="bg-white divide-y divide-gray-200 dark:bg-gray-800 dark:divide-gray-700 dark:text-gray-200">
                            @php($visibleTranslations = $translations)
                            @forelse ($visibleTranslations as $translation)
                                <tr>
                                    <td class="px-6 py-4 whitespace-nowrap">{{ $translation->delegation->label }}</td>
                                    <td class="px-6 py-4 whitespace-nowrap">{{ $translation->language_label }}
                                        @if ((int) ($translation->outdated_count ?? 0) > 0)
                                            <span class="ml-2 inline-flex items-center rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-900 dark:bg-amber-900 dark:text-amber-100">{{ trans_choice('translation.questions_outdated', (int) $translation->outdated_count, ['count' => $translation->outdated_count]) }}</span>
                                        @endif
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-black">
                                        <!-- Buttons for actions -->
                                        <a href="{{ route('translation.sections', ['translationId' => $translation->id]) }}"
                                            class="bg-blue-500 hover:bg-blue-600 text-black font-semibold py-2 px-4 rounded-lg">{{ __('translation.view_sections') }}</a> <x-help key="translation.view_sections" />
                                        @if (Auth::user()->can('manage-exam') && \Illuminate\Support\Facades\Route::has('translations.destroy'))
                                            <form action="{{ route('translations.destroy', ['translation' => $translation->id]) }}"
                                                method="POST">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="text-black hover:text-red-900 ml-4">{{ __('translation.delete') }}</button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                        @empty


                                <tr><td colspan="3"><x-empty-state>{{ __('translation.no_translations_found') }}<x-slot name="action">@can('manage-exam')
<x-button variant="success" href="{{ route('translation.create') }}">{{ __('translation.create_new_translation') }}</x-button>@endcan</x-slot></x-empty-state></td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="mt-6 flex flex-wrap items-center gap-3">
                <x-button href="{{ route('glossary.index') }}">{{ __('translation.glossary_open') }}</x-button> <x-help key="translation.glossary_open" />
                @can('manage-exam')
                    <x-button variant="success" href="{{ route('translation.create') }}">{{ __('translation.create_new_translation') }}</x-button> <x-help key="translation.create_translation" />
                @endcan
            </div>

        </div>
    </div>
</x-app-layout>
