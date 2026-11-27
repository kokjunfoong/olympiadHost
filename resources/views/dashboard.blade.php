<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
            {{ __('Dashboard') }}
        </h2>
    </x-slot>

    <!-- Add this script block in your Blade view -->
    <script>
        function redirectToSection(sectionId) {
            // Redirect to the section page
            window.location.href = '/sections/' + sectionId;
        }
    </script>


    <div class="py-12">

        <h2 class="font-semibold text-4xl text-gray-800 dark:text-gray-200 text-center mb-4">
            Sections
        </h2>
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <!-- Display Sections Table -->
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6 bg-white border-b border-gray-200">
                    <table class="min-w-full divide-y divide-gray-200">
                        <!-- Table header -->
                        <thead class="bg-gray-50">
                            <tr>
                                <th
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                    Title</th>
                                <th
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                    Description</th>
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
                                        <button onclick="redirectToSection({{ $section->id }})"
                                            style="background-color: #6366f1; color: white; padding: 8px 16px; border: none; border-radius: 6px; cursor: pointer; font-weight: bold; transition: background-color 0.3s;"
                                            onmouseover="this.style.backgroundColor='#4f46e5'"
                                            onmouseout="this.style.backgroundColor='#6366f1'">
                                            View
                                        </button> <x-help key="dashboard.view_section" />
                                        <br></br>
                                        @can('manage-exam')
                                            <form action="{{ route('sections.delete', ['section' => $section->id]) }}"
                                                method="POST">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit"
                                                    style="background-color: #f44336; color: white; padding: 8px 16px; border: none; border-radius: 6px; cursor: pointer; font-weight: bold; transition: background-color 0.3s;"
                                                    onmouseover="this.style.backgroundColor='#d32f2f'"
                                                    onmouseout="this.style.backgroundColor='#f44336'">
                                                    Delete
                                                </button> <x-help key="dashboard.delete_section" />
                                            </form>
                                        @endcan
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="3" class="px-6 py-4 whitespace-nowrap text-center">No sections found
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
                    <a href="{{ route('create') }}"
                        class="bg-green-500 hover:bg-green-600 text-white font-semibold py-2 px-4 rounded-lg">Create New
                        Section</a> <x-help key="dashboard.create_section" />
                </div>
            @endcan

            <!-- Button to Edit Header -->
            @can('manage-exam')
                <div class="mt-6">
                    <a href="{{ route('additions.headerEditor') }}"
                        class="bg-green-500 hover:bg-green-600 text-white font-semibold py-2 px-4 rounded-lg">Edit
                        Header</a> <x-help key="dashboard.edit_header" />
                </div>
            @endcan

            <!-- Button to Edit Footer -->
            @can('manage-exam')
            <div class="mt-6">
                <a href="{{ route('additions.footerEditor') }}"
                    class="bg-green-500 hover:bg-green-600 text-white font-semibold py-2 px-4 rounded-lg">Edit
                    Footer</a> <x-help key="dashboard.edit_footer" />
            </div>
            @endcan
            <br><br>

            @can('manage-exam')
                <div class="mt-6 bg-white shadow-sm sm:rounded-lg p-6">
                    <h3 class="font-semibold mb-2">Translations <x-help key="dashboard.translation_status" /></h3>
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Delegation</th>
                                <th class="px-6 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Language</th>
                                <th class="px-6 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Final sections</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($translationStatus as $t)
                                <tr>
                                    <td class="px-6 py-2">{{ $t->delegation?->name }}</td>
                                    <td class="px-6 py-2">{{ $t->language }}</td>
                                    <td class="px-6 py-2" data-final="{{ $t->finalisations_count }}">{{ $t->finalisations_count }} / {{ $sections->count() }}@if ($sections->count() > 0 && $t->finalisations_count >= $sections->count()) (final)@endif</td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="px-6 py-2 text-center">No translations yet</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            @endcan

            <!-- Button to View all students -->
            @can('manage-exam')
                <div class="mt-6">
                    <a href="{{ route('students.index') }}"
                        class="bg-green-500 hover:bg-green-600 text-white font-semibold py-2 px-4 rounded-lg">View all
                        students</a> <x-help key="dashboard.all_students" />
                </div>
            @endcan

            <!-- Button to View all delegations -->
            @can('manage-exam')
                <div class="mt-6">
                    <a data-tour="dashboard-delegations" href="{{ route('delegations.index') }}"
                        class="bg-green-500 hover:bg-green-600 text-white font-semibold py-2 px-4 rounded-lg">View all
                        delegations</a> <x-help key="dashboard.all_delegations" />
                </div>
            @endcan

            @can('manage-users')
                <div class="mt-6">
                    <a data-tour="dashboard-users" href="{{ route('users.index') }}"
                        class="bg-green-500 hover:bg-green-600 text-white font-semibold py-2 px-4 rounded-lg">Manage
                        Users</a> <x-help key="dashboard.manage_users" />
                    <a data-tour="dashboard-ai" href="{{ route('ai.settings') }}"
                        class="bg-green-500 hover:bg-green-600 text-white font-semibold py-2 px-4 rounded-lg">AI
                        Settings</a> <x-help key="dashboard.ai_settings" />
                    <a href="{{ route('audit.index') }}"
                        class="bg-green-500 hover:bg-green-600 text-white font-semibold py-2 px-4 rounded-lg">Audit
                        trail</a> <x-help key="audit.index" />
                </div>
            @endcan
            @if (auth()->user()->leaderDelegationIds())
                <div class="mt-6">
                    <a href="{{ route('audit.mine') }}" class="text-blue-600 hover:text-blue-900">Audit trail of your delegation</a> <x-help key="audit.mine" />
                </div>
            @endif
            <div class="mt-6">
                <a href="{{ route('ai.models') }}" class="text-blue-600 hover:text-blue-900">AI models</a>
            </div>
        </div>
    </div>
</x-app-layout>
