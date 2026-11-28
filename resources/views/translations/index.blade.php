<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
            {{ __('Translations') }}
        </h2>
    </x-slot>

    <div class="py-12">

        <h2 class="font-semibold text-4xl text-gray-800 dark:text-gray-200 text-center mb-4">
            Translations
        </h2>
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <!-- Display Translations Table -->
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6 bg-white border-b border-gray-200 overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <!-- Table header -->
                        <thead class="bg-gray-50">
                            <tr>
                                <th
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                    Delegation Name <x-help key="translation.delegation" /></th>
                                <th
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                    Language</th>
                                <th
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                    Actions</th>
                            </tr>
                        </thead>
                        <!-- Table body -->
                        <tbody class="bg-white divide-y divide-gray-200">
                            @php($visibleTranslations = $translations)
                            @forelse ($visibleTranslations as $translation)
                                <tr>
                                    <td class="px-6 py-4 whitespace-nowrap">{{ $translation->delegation->name }}</td>
                                    <td class="px-6 py-4 whitespace-nowrap">{{ $translation->language }}</td>
                                    <td class="px-6 py-4 whitespace-nowrap text-black">
                                        <!-- Buttons for actions -->
                                        <a href="{{ route('translation.sections', ['translationId' => $translation->id]) }}"
                                            class="bg-blue-500 hover:bg-blue-600 text-black font-semibold py-2 px-4 rounded-lg">View
                                            Sections</a> <x-help key="translation.view_sections" />
                                        @if (Auth::user()->can('manage-exam') && \Illuminate\Support\Facades\Route::has('translations.destroy'))
                                            <form action="{{ route('translations.destroy', ['translation' => $translation->id]) }}"
                                                method="POST">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="text-black hover:text-red-900 ml-4">Delete</button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                        @empty


                                <tr>
                                    <td colspan="3" class="px-6 py-4 whitespace-nowrap text-center">No translations found</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Button to Create New Translation -->
            @can('manage-exam')
                <div class="mt-6">
                    <a href="{{ route('translation.create') }}"
                        class="bg-green-500 hover:bg-green-600 text-white font-semibold py-2 px-4 rounded-lg">Create New
                        Translation</a> <x-help key="translation.create_translation" />
                </div>
            @endcan

        </div>
    </div>
</x-app-layout>
