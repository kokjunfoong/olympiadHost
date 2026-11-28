<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
            {{ __('common.dashboard') }}
        </h2>
    </x-slot>

    <!-- Add this script block in your Blade view -->


    <div class="py-12">

        <h2 class="font-semibold text-4xl text-gray-800 dark:text-gray-200 text-center mb-4">
            {{ __('common.sections') }}
        </h2>
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <!-- Display Sections Table -->
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6 bg-white border-b border-gray-200 overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <!-- Table header -->
                        <thead class="bg-gray-50">
                            <tr>
                                <th
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                    {{ __('common.title') }}</th>
                                <th
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                    {{ __('common.description') }}</th>
                            </tr>
                        </thead>
                        <!-- Table body -->
                        <tbody class="bg-white divide-y divide-gray-200">
                            @forelse ($sections as $section)
                                <tr>
                                    <td class="px-6 py-4 whitespace-nowrap">{{ $section->title }}</td>
                                    <td class="px-6 py-4 whitespace-nowrap">{{ $section->description }}</td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <!-- Buttons for actions -->
                                        <button data-href="/sections/{{ $section->id }}"
                                            class="inline-block rounded-md bg-indigo-500 hover:bg-indigo-600 px-4 py-2 text-sm font-semibold text-white transition-colors"
                                            data-hover-bg="#4f46e5">
                                            {{ __('common.view') }}
                                        </button> <x-help key="dashboard.view_section" />
                                        <br>
                                        @can('manage-exam')
                                            <form action="{{ route('sections.delete', ['section' => $section->id]) }}"
                                                method="POST">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit"
                                                    class="inline-block rounded-md bg-red-500 hover:bg-red-700 px-4 py-2 text-sm font-semibold text-white transition-colors"
                                                    data-hover-bg="#d32f2f">
                                                    {{ __('common.delete') }}
                                                </button> <x-help key="dashboard.delete_section" />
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
                    <a href="{{ route('create') }}"
                        class="bg-green-500 hover:bg-green-600 text-white font-semibold py-2 px-4 rounded-lg">{{ __('common.create_new_section') }}</a> <x-help key="dashboard.create_section" />
                </div>
            @endif

            <!-- Button to Edit Header -->
            @can('manage-exam')
                <div class="mt-6">
                    <a href="{{ route('additions.headerEditor') }}"
                        class="bg-green-500 hover:bg-green-600 text-white font-semibold py-2 px-4 rounded-lg">{{ __('common.edit_header') }}</a> <x-help key="dashboard.edit_header" />
                </div>
            @endcan

            <!-- Button to Edit Footer -->
            @can('manage-exam')
            <div class="mt-6">
                <a href="{{ route('additions.footerEditor') }}"
                    class="bg-green-500 hover:bg-green-600 text-white font-semibold py-2 px-4 rounded-lg">{{ __('common.edit_footer') }}</a> <x-help key="dashboard.edit_footer" />
            </div>
            @endcan
            <br><br>

            @can('manage-exam')
                <div class="mt-6 bg-white shadow-sm sm:rounded-lg p-6 overflow-x-auto">
                    <h3 class="font-semibold mb-2">{{ __('common.translations') }} <x-help key="dashboard.translation_status" /></h3>
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('common.delegation') }}</th>
                                <th class="px-6 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('common.language') }}</th>
                                <th class="px-6 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('common.final_sections') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($translationStatus as $t)
                                <tr>
                                    <td class="px-6 py-2">{{ $t->delegation?->name }}</td>
                                    <td class="px-6 py-2">{{ $t->language }}</td>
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
                    <a href="{{ route('students.index') }}"
                        class="bg-green-500 hover:bg-green-600 text-white font-semibold py-2 px-4 rounded-lg">{{ __('common.view_all_students') }}</a> <x-help key="dashboard.all_students" />
                </div>
            @endcan

            <!-- Button to View all delegations -->
            @can('manage-exam')
                <div class="mt-6">
                    <a data-tour="dashboard-delegations" href="{{ route('delegations.index') }}"
                        class="bg-green-500 hover:bg-green-600 text-white font-semibold py-2 px-4 rounded-lg">{{ __('common.view_all_delegations') }}</a> <x-help key="dashboard.all_delegations" />
                </div>
            @endcan

            @can('manage-users')
                <div class="mt-6">
                    <a data-tour="dashboard-users" href="{{ route('users.index') }}"
                        class="bg-green-500 hover:bg-green-600 text-white font-semibold py-2 px-4 rounded-lg">{{ __('common.manage_users') }}</a> <x-help key="dashboard.manage_users" />
                    <a data-tour="dashboard-ai" href="{{ route('ai.settings') }}"
                        class="bg-green-500 hover:bg-green-600 text-white font-semibold py-2 px-4 rounded-lg">{{ __('common.ai_settings') }}</a> <x-help key="dashboard.ai_settings" />
                    <a href="{{ route('audit.index') }}"
                        class="bg-green-500 hover:bg-green-600 text-white font-semibold py-2 px-4 rounded-lg">{{ __('common.audit_trail') }}</a> <x-help key="audit.index" />
                    <a href="{{ route('ui-translations.index') }}"
                        class="bg-green-500 hover:bg-green-600 text-white font-semibold py-2 px-4 rounded-lg">{{ __('localization.title') }}</a>
                </div>
            @endcan
            @if (auth()->user()->leaderDelegationIds())
                <div class="mt-6">
                    <a href="{{ route('audit.mine') }}" class="text-blue-600 hover:text-blue-900">{{ __('common.audit_trail_of_your_delegation') }}</a> <x-help key="audit.mine" />
                </div>
            @endif
            <div class="mt-6">
                <a href="{{ route('ai.models') }}" class="text-blue-600 hover:text-blue-900">{{ __('common.ai_models') }}</a>
            </div>
        </div>
    </div>
</x-app-layout>
