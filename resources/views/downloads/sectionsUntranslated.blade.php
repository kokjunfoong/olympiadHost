<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="__('common.downloads_for_untranslated_examinati')" />
    </x-slot>

    <div class="py-12">

        <h2 class="font-semibold text-4xl text-gray-800 dark:text-gray-200 text-center mb-4">
            {{ __('common.all_sections') }}
        </h2>
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <!-- Display Sections Table -->
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg dark:bg-gray-800 dark:text-gray-200">
                <div class="p-6 bg-white border-b border-gray-200 overflow-x-auto dark:bg-gray-800 dark:border-gray-700 dark:text-gray-200 scroll-cue">
                    <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                        <!-- Table header -->
                        <thead class="bg-gray-50 dark:bg-gray-700">
                            <tr>
                                <th
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider dark:text-gray-400">
                                    {{ __('common.title') }}</th>
                                <th
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider dark:text-gray-400">
                                    {{ __('common.description') }}</th>
                                <th
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider dark:text-gray-400">
                                    {{ __('sections.owner') }}</th>
                            </tr>
                        </thead>
                        <!-- Table body -->
                        <tbody class="bg-white divide-y divide-gray-200 dark:bg-gray-800 dark:divide-gray-700 dark:text-gray-200">
                            @forelse ($sections as $section)
                                <tr>
                                    <td class="px-6 py-4 whitespace-nowrap">{{ $section->title }}</td>
                                    <td class="px-6 py-4 whitespace-nowrap">{{ $section->description }}</td>
                                    <td class="px-6 py-4 whitespace-nowrap">{{ $section->ownerDelegation?->label ?? __('common.original_sections') }}@if ($section->is_shared) <span class="text-green-700 dark:text-green-300">({{ __('sections.shared_badge') }})</span>@endif</td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <!-- Download PDF button -->
                                        <a href="{{ route('downloads.downloadUntranslatedPdf', ['sectionId' => $section->id]) }}"
                                            class="text-black hover:text-indigo-900">
                                            {{ __('common.download_pdf') }}
                                        </a> <x-help key="downloads.download_pdf" />
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="4"><x-empty-state>{{ __('common.no_sections_available') }}</x-empty-state></td></tr>
                            @endforelse

                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
