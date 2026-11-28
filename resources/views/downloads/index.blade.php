<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="__('common.dashboard')" />
    </x-slot>

    <!-- Add this script block in your Blade view -->


    <div class="py-12">

        <h2 class="font-semibold text-4xl text-gray-800 dark:text-gray-200 text-center mb-4">
            {{ __('common.sections') }}
        </h2>
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <!-- Display Sections Table -->
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg dark:bg-gray-800 dark:text-gray-200">
                <div class="p-6 bg-white border-b border-gray-200 overflow-x-auto dark:bg-gray-800 dark:border-gray-700 dark:text-gray-200">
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
                                        <button class="text-indigo-600 hover:text-indigo-900 dark:text-indigo-400 dark:hover:text-indigo-300"
                                            data-href="/sections/{{ $section->id }}">
                                            {{ __('common.view') }}
                                        </button>
                                        @can('manage-exam')
                                            <form action="{{ route('sections.delete', ['section' => $section->id]) }}"
                                                method="POST">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit"
                                                    class="text-red-600 hover:text-red-900 ml-4">{{ __('common.delete') }}</button>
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
            @can('manage-exam')
                <div class="mt-6">
                    <x-button variant="success" href="{{ route('create') }}">{{ __('common.create_new_section') }}</x-button>
                </div>
            @endcan

            @can('manage-users')
                <div class="mt-6">
                    <x-button variant="success" href="{{ route('users.index') }}">{{ __('common.manage_users') }}</x-button>
                </div>
            @endcan
        </div>
    </div>
</x-app-layout>
