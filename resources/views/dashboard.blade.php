<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="__('common.dashboard')" />
    </x-slot>

    <!-- Add this script block in your Blade view -->


    <div class="py-12">

        <h2 class="font-semibold text-4xl text-gray-800 dark:text-gray-200 text-center mb-4">
            {{ __('common.sections') }}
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
                            </tr>
                        </thead>
                        <!-- Table body -->
                        <tbody class="bg-white divide-y divide-gray-200 dark:bg-gray-800 dark:divide-gray-700 dark:text-gray-200">
                            @forelse ($sections as $section)
                                <tr>
                                    <td class="px-6 py-4 whitespace-nowrap">{{ $section->title }}</td>
                                    <td class="px-6 py-4 whitespace-nowrap">{{ $section->description }}</td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <!-- Buttons for actions -->
                                        <button data-href="/sections/{{ $section->id }}"
                                            class="inline-block rounded-md bg-indigo-600 hover:bg-indigo-700 px-4 py-2 text-sm font-semibold text-white transition-colors"
                                            data-hover-bg="#4338ca">
                                            {{ __('common.view') }}
                                        </button> <x-help key="dashboard.view_section" />
                                        <br>
                                        @can('manage-exam')
                                            <form action="{{ route('sections.delete', ['section' => $section->id]) }}"
                                                method="POST">
                                                @csrf
                                                @method('DELETE')
                                                <x-button variant="danger" class="inline-block" type="submit"
                                                   
                                                    data-hover-bg="#d32f2f">
                                                    {{ __('common.delete') }}
                                                </x-button> <x-help key="dashboard.delete_section" />
                                            </form>
                                        @endcan
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="3" class="px-6 py-4 whitespace-nowrap text-center">{{ __('common.no_sections_found') }}
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Button to Create New Section -->
            @if (auth()->user()->can('manage-exam') || \App\Models\Section::authoringDelegationFor(auth()->user()) !== null)
                <div class="mt-6">
                    <x-button variant="success" href="{{ route('create') }}">{{ __('common.create_new_section') }}</x-button> <x-help key="dashboard.create_section" />
                </div>
            @endif

            <!-- Button to Edit Header -->
            @can('manage-exam')
                <div class="mt-6">
                    <x-button variant="success" href="{{ route('additions.headerEditor') }}">{{ __('common.edit_header') }}</x-button> <x-help key="dashboard.edit_header" />
                </div>
            @endcan

            <!-- Button to Edit Footer -->
            @can('manage-exam')
            <div class="mt-6">
                <x-button variant="success" href="{{ route('additions.footerEditor') }}">{{ __('common.edit_footer') }}</x-button> <x-help key="dashboard.edit_footer" />
            </div>
            @endcan
            <br><br>

            @can('manage-exam')
                <div class="mt-6 bg-white shadow-sm sm:rounded-lg p-6 overflow-x-auto dark:bg-gray-800 dark:text-gray-200 scroll-cue">
                    <h3 class="font-semibold mb-2">{{ __('common.translations') }} <x-help key="dashboard.translation_status" /></h3>
                    <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                        <thead class="bg-gray-50 dark:bg-gray-700">
                            <tr>
                                <th class="px-6 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider dark:text-gray-400">{{ __('common.delegation') }}</th>
                                <th class="px-6 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider dark:text-gray-400">{{ __('common.language') }}</th>
                                <th class="px-6 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider dark:text-gray-400">{{ __('common.final_sections') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($translationStatus as $t)
                                <tr>
                                    <td class="px-6 py-2">{{ $t->delegation?->label }}</td>
                                    <td class="px-6 py-2">{{ $t->language_label }}</td>
                                    <td class="px-6 py-2" data-final="{{ $t->finalisations_count }}">{{ $t->finalisations_count }} / {{ $sections->count() }}@if ($sections->count() > 0 && $t->finalisations_count >= $sections->count()) {{ __('common.final_marker') }}@endif</td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="px-6 py-2 text-center">{{ __('common.no_translations_yet') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            @endcan

            <!-- Button to View all students -->
            @can('manage-exam')
                <div class="mt-6">
                    <x-button variant="success" href="{{ route('students.index') }}">{{ __('common.view_all_students') }}</x-button> <x-help key="dashboard.all_students" />
                </div>
            @endcan

            <!-- Button to View all delegations -->
            @can('manage-exam')
                <div class="mt-6">
                    <x-button variant="success" data-tour="dashboard-delegations" href="{{ route('delegations.index') }}">{{ __('common.view_all_delegations') }}</x-button> <x-help key="dashboard.all_delegations" />
                </div>
            @endcan

            @can('manage-users')
                <div class="mt-6">
                    <x-button variant="success" data-tour="dashboard-users" href="{{ route('users.index') }}">{{ __('common.manage_users') }}</x-button> <x-help key="dashboard.manage_users" />
                    <x-button variant="success" data-tour="dashboard-ai" href="{{ route('ai.settings') }}">{{ __('common.ai_settings') }}</x-button> <x-help key="dashboard.ai_settings" />
                    <x-button variant="success" href="{{ route('audit.index') }}">{{ __('common.audit_trail') }}</x-button> <x-help key="audit.index" />
                    <x-button variant="success" href="{{ route('settings.source-language') }}">{{ __('settings.source_language') }}</x-button>
                    <x-button variant="success" href="{{ route('ui-translations.index') }}">{{ __('localization.title') }}</x-button>
                </div>
            @endcan
            @if (auth()->user()->leaderDelegationIds())
                <div class="mt-6">
                    <a href="{{ route('audit.mine') }}" class="text-blue-600 hover:text-blue-900 dark:text-blue-400">{{ __('common.audit_trail_of_your_delegation') }}</a> <x-help key="audit.mine" />
                </div>
            @endif
            <div class="mt-6">
                <a href="{{ route('ai.models') }}" class="text-blue-600 hover:text-blue-900 dark:text-blue-400">{{ __('common.ai_models') }}</a>
            </div>
        </div>
    </div>
</x-app-layout>
