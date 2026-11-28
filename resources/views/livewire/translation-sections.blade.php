<div class="py-12">

    <h2 class="font-semibold text-4xl text-gray-800 dark:text-gray-200 text-center mb-4">
        {{ $translation->language }} Translations
    </h2>
    <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
        <!-- Display Sections Table -->
        <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
            <div class="p-6 bg-white border-b border-gray-200 overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <!-- Table header -->
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                Title</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                    Description</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                        Actions</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                    State <x-help key="translation.final_state" /></th>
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
                                    <a href="{{ route('translations.questions', ['translationId' => $translation->id, 'sectionId' => $section->id]) }}"
                                        class="bg-blue-500 hover:bg-blue-600 text-black font-semibold py-2 px-4 rounded-lg">View
                                        Questions</a>

                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">{{ in_array($section->id, $finalIds, true) ? 'Final' : 'Draft' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="3" class="px-6 py-4 whitespace-nowrap text-center">No sections found
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
                <div class="mt-4 flex gap-4">
                    @can('translate', $translation->delegation)
                        <form method="POST" action="{{ route('translations.finalise', $translation->id) }}" data-confirm="Mark every section final?">
                            @csrf
                            <button type="submit" class="bg-green-500 hover:bg-green-700 text-black font-bold py-2 px-4 rounded">Mark all sections final</button> <x-help key="translation.finalise" />
                        </form>
                    @endcan
                    @if ($canReopen)
                        <form method="POST" action="{{ route('translations.reopen', $translation->id) }}">
                            @csrf
                            <button type="submit" class="bg-red-500 hover:bg-red-700 text-black font-bold py-2 px-4 rounded">Reopen all sections</button> <x-help key="translation.reopen" />
                        </form>
                    @endif
                </div>
            </div>
        </div>

    </div>
</div>
