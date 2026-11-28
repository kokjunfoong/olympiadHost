<x-app-layout>
    <x-slot name="header">
        <h2 class="text-gray-800 dark:text-gray-200 font-semibold text-xl leading-tight">
            {{ $section->title }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6 bg-white border-b border-gray-200 overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <!-- Table header -->
                        <thead class="bg-gray-50">
                            <tr>
                                <th
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                    Title</th>
                                <th
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                    Descriptions</th>
                                <th
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                    Actions</th>
                            </tr>
                        </thead>
                        <!-- Table body -->
                        <tbody class="bg-white divide-y divide-gray-200">
                            @forelse ($questions as $question)
                                <tr>
                                    <td class="px-6 py-4 whitespace-nowrap">{{ $question->title }}</td>
                                    <td class="px-6 py-4 whitespace-nowrap">{{ $question->description }}</td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                    @if ($canAuthor)
                                        <a href="{{ route('questions.editor', ['question' => $question->id]) }}"
                                            style="background-color: #6366f1; color: white; padding: 8px 16px; border: none; border-radius: 6px; cursor: pointer; font-weight: bold; transition: background-color 0.3s;"
                                            data-hover-bg="#4f46e5">Edit Question</a> <x-help key="questions.edit_question" /><br><br>
                                        <form method="POST"
                                            action="{{ route('questions.destroy', ['question' => $question->id]) }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit"
                                            style="background-color: #f44336; color: white; padding: 8px 16px; border: none; border-radius: 6px; cursor: pointer; font-weight: bold; transition: background-color 0.3s;"
                                            data-hover-bg="#d32f2f">Delete</button> <x-help key="questions.delete_question" />
                                        </form>
                                    @endif

                                    @unless ($canAuthor)
                                    <a href="{{ route('questions.editor', ['question' => $question->id]) }}"
                                        style="background-color: #6366f1; color: white; padding: 8px 16px; border: none; border-radius: 6px; cursor: pointer; font-weight: bold; transition: background-color 0.3s;"
                                            data-hover-bg="#4f46e5">View Question</a> <x-help key="questions.view_question" /><br>
                                    @endunless
                                    </td>
                                </tr>

                            @empty
                                <tr>
                                    <td colspan="3" class="px-6 py-4 whitespace-nowrap text-center">No questions
                                        found</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            @if ($canAuthor)
            <div class="mt-6">
                <a href="{{ route('questions.create', ['section' => $section->id]) }}"
                    class="bg-blue-500 hover:bg-blue-600 text-white font-semibold py-2 px-4 rounded-lg">Create New
                    Question</a> <x-help key="questions.create_question" />
            </div>
            <form method="POST" action="{{ route('sections.update', $section) }}" class="mt-6 max-w-lg">
                @csrf
                @method('PUT')
                <h3 class="text-lg font-semibold mb-2 text-gray-800 dark:text-gray-200">Edit section</h3>
                <label for="section-title" class="block text-sm font-medium text-gray-700 dark:text-gray-300">Title</label>
                <input id="section-title" type="text" name="title" value="{{ old('title', $section->title) }}" required maxlength="255" class="form-input w-full mb-2">
                <label for="section-description" class="block text-sm font-medium text-gray-700 dark:text-gray-300">Description</label>
                <textarea id="section-description" name="description" rows="3" required class="form-textarea w-full mb-2">{{ old('description', $section->description) }}</textarea>
                <button type="submit" class="bg-blue-500 hover:bg-blue-600 text-white font-semibold py-2 px-4 rounded-lg">Save section</button>
            </form>
            @endif
            @if ($section->owner_delegation_id)
                <p class="mt-4 text-sm text-gray-500">Written by {{ $section->ownerDelegation?->name }} for its own practice; only that delegation and the host see it.</p>
            @endif
        </div>
    </div>
</x-app-layout>
