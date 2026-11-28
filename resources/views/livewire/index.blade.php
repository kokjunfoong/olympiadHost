<!-- resources/views/sections/index.blade.php -->

<x-app-layout>
    <div class="py-12">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            @if (auth()->user()->can('manage-exam') || \App\Models\Section::authoringDelegationFor(auth()->user()) !== null)
                <div class="mb-4" data-create-section>
                    <x-button variant="success" href="{{ route('create') }}">{{ __('common.create_new_section') }}</x-button> <x-help key="dashboard.create_section" />
                </div>
            @endif
            <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-sm sm:rounded-lg dark:text-gray-200">
                <div class="p-6 text-gray-900 dark:text-gray-100 overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                        <!-- Table header -->
                        <thead class="bg-gray-50 dark:bg-gray-700">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider dark:text-gray-400">{{ __('common.title') }}</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider dark:text-gray-400">{{ __('common.description') }}</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider dark:text-gray-400">{{ __('common.actions') }}</th>
                            </tr>
                        </thead>
                        <!-- Table body -->
                        <tbody class="bg-white divide-y divide-gray-200 dark:divide-gray-700 dark:bg-gray-800 dark:text-gray-200">
                            <!-- Loop through sections -->
                            @forelse ($sections as $section)
                                <tr>
                                    <td class="px-6 py-4 whitespace-nowrap">{{ $section->title }}</td>
                                    <td class="px-6 py-4 whitespace-nowrap">{{ $section->description }}</td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <!-- Buttons for actions -->
                                        <a href="{{ route('sections.show', $section) }}" class="text-indigo-600 hover:text-indigo-900 dark:text-indigo-400 dark:hover:text-indigo-300">{{ __('common.view_questions') }}</a>
                                        @if ($section->canBeAuthoredBy(auth()->user()))
                                            <form action="{{ route('sections.delete', $section) }}" method="POST" class="inline"
                                                data-confirm="{{ __('common.confirm_delete_section') }}">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="text-red-600 hover:text-red-900 ml-4">{{ __('common.delete') }}</button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="3"><x-empty-state>{{ __('common.no_sections_found') }}<x-slot name="action">@if (auth()->user()->can('manage-exam') || \App\Models\Section::authoringDelegationFor(auth()->user()) !== null)
<x-button variant="success" href="{{ route('create') }}">{{ __('common.create_new_section') }}</x-button>@endif</x-slot></x-empty-state></td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
