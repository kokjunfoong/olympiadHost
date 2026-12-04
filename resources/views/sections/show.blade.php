<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="$section->title" />
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg dark:bg-gray-800 dark:text-gray-200">
                <div class="p-6 bg-white border-b border-gray-200 overflow-x-auto dark:bg-gray-800 dark:border-gray-700 dark:text-gray-200 scroll-cue">
                    <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                        <!-- Table header -->
                        <thead class="bg-gray-50 dark:bg-gray-700">
                            <tr>
                                <th
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider dark:text-gray-400">
                                    {{ __('sections.title') }}</th>
                                <th
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider dark:text-gray-400">
                                    {{ __('sections.descriptions') }}</th>
                                <th
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider dark:text-gray-400">
                                    {{ __('sections.actions') }}</th>
                            </tr>
                        </thead>
                        <!-- Table body -->
                        <tbody class="bg-white divide-y divide-gray-200 dark:bg-gray-800 dark:divide-gray-700 dark:text-gray-200">
                            @forelse ($questions as $question)
                                <tr>
                                    <td class="px-6 py-4 whitespace-nowrap">{{ $question->title }}</td>
                                    <td class="px-6 py-4 whitespace-nowrap">{{ $question->description }}</td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                    @if ($canAuthor)
                                        <a href="{{ route('questions.editor', ['question' => $question->id]) }}"
                                            class="inline-block rounded-md bg-indigo-600 hover:bg-indigo-700 px-4 py-2 text-sm font-semibold text-white transition-colors"
                                            data-hover-bg="#4338ca">{{ __('sections.edit_question') }}</a> <x-help key="questions.edit_question" /><br><br>
                                        <form method="POST"
                                            action="{{ route('questions.destroy', ['question' => $question->id]) }}">
                                            @csrf
                                            @method('DELETE')
                                            <x-button variant="danger" class="inline-block" type="submit"
                                           
                                            data-hover-bg="#d32f2f">{{ __('sections.delete') }}</x-button> <x-help key="questions.delete_question" />
                                        </form>
                                    @endif

                                    @unless ($canAuthor)
                                    <a href="{{ route('questions.editor', ['question' => $question->id]) }}"
                                        class="inline-block rounded-md bg-indigo-600 hover:bg-indigo-700 px-4 py-2 text-sm font-semibold text-white transition-colors"
                                            data-hover-bg="#4338ca">{{ __('sections.view_question') }}</a> <x-help key="questions.view_question" /><br>
                                    @endunless
                                    </td>
                                </tr>

                            @empty
                                <tr><td colspan="3"><x-empty-state>{{ __('sections.no_questions_found') }}<x-slot name="action">@if ($canAuthor)
<x-button variant="success" href="{{ route('questions.create', ['section' => $section->id]) }}">{{ __('sections.create_new_question') }}</x-button>@endif</x-slot></x-empty-state></td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            @if ($canAuthor)
            <div class="mt-6">
                <a href="{{ route('questions.create', ['section' => $section->id]) }}"
                    class="bg-blue-600 hover:bg-blue-700 text-white font-semibold py-2 px-4 rounded-lg">{{ __('sections.create_new_question') }}</a> <x-help key="questions.create_question" />
            </div>
            <form method="POST" action="{{ route('sections.share', $section) }}" class="mt-6 max-w-lg">
                @csrf
                <input type="hidden" name="shared" value="{{ $section->is_shared ? 0 : 1 }}">
                <h3 class="text-lg font-semibold mb-1 text-gray-800 dark:text-gray-200">{{ __('sections.sharing') }}</h3>
                <p class="mb-2 text-sm text-gray-600 dark:text-gray-400">{{ __('sections.sharing_hint') }}</p>
                <x-button variant="{{ $section->is_shared ? 'secondary' : 'primary' }}" type="submit">{{ __($section->is_shared ? 'sections.stop_sharing' : 'sections.share_with_everyone') }}</x-button>
            </form>
            <form method="POST" action="{{ route('sections.update', $section) }}" class="mt-6 max-w-lg">
                @csrf
                @method('PUT')
                <h3 class="text-lg font-semibold mb-2 text-gray-800 dark:text-gray-200">{{ __('sections.edit_section') }}</h3>
                <label for="section-title" class="block text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('sections.title') }}</label>
                <input id="section-title" type="text" name="title" value="{{ old('title', $section->title) }}" required maxlength="255" class="form-input w-full mb-2 @error('title') border-red-500 @enderror">
                @error('title')<p class="mb-2 text-sm font-medium text-red-700 dark:text-red-300">{{ $message }}</p>@enderror
                <label for="section-description" class="block text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('sections.description') }}</label>
                <textarea id="section-description" name="description" rows="3" required class="form-textarea w-full mb-2 @error('description') border-red-500 @enderror">{{ old('description', $section->description) }}</textarea>
                @error('description')<p class="mb-2 text-sm font-medium text-red-700 dark:text-red-300">{{ $message }}</p>@enderror
                <x-button variant="primary" type="submit">{{ __('sections.save_section') }}</x-button>
            </form>
            <div class="mt-8 max-w-3xl">
                <h3 class="text-lg font-semibold mb-1 text-gray-800 dark:text-gray-200">{{ __('sections.front_pages') }}</h3>
                <p class="mb-3 text-sm text-gray-600 dark:text-gray-400">{{ __('sections.front_pages_hint') }}</p>
                <ol class="mb-3 space-y-2">
                    @forelse ($section->frontPages as $page)
                        <li class="flex flex-wrap items-center gap-2 rounded border border-gray-200 p-2 dark:border-gray-700 dark:text-gray-200">
                            <span class="font-medium">{{ $loop->iteration }}. {{ $page->title }}</span>
                            <a class="text-blue-600 underline dark:text-blue-400" href="{{ route('front-pages.edit', [$section, $page]) }}">{{ __('sections.edit_front_page') }}</a>
                            @unless ($loop->first)
                                <form method="POST" action="{{ route('front-pages.move', [$section, $page]) }}" class="inline">@csrf<input type="hidden" name="direction" value="up"><x-button variant="secondary" type="submit">{{ __('sections.move_up') }}</x-button></form>
                            @endunless
                            @unless ($loop->last)
                                <form method="POST" action="{{ route('front-pages.move', [$section, $page]) }}" class="inline">@csrf<input type="hidden" name="direction" value="down"><x-button variant="secondary" type="submit">{{ __('sections.move_down') }}</x-button></form>
                            @endunless
                            <form method="POST" action="{{ route('front-pages.destroy', [$section, $page]) }}" class="inline">@csrf @method('DELETE')<x-button variant="danger" type="submit">{{ __('sections.delete') }}</x-button></form>
                        </li>
                    @empty
                        <li class="text-sm text-gray-500 dark:text-gray-400">{{ __('sections.no_front_pages') }}</li>
                    @endforelse
                </ol>
                <x-button variant="success" href="{{ route('front-pages.create', $section) }}">{{ __('sections.add_front_page') }}</x-button>
            </div>
            @endif
            @if ($section->is_shared)
                <p class="mt-4 text-sm font-medium text-green-700 dark:text-green-300">{{ __('sections.shared_badge') }}</p>
            @endif
            @if ($section->owner_delegation_id)
                <p class="mt-4 text-sm text-gray-500 dark:text-gray-400">{{ __('sections.written_by', ['name' => $section->ownerDelegation?->name]) }}</p>
            @endif
        </div>
    </div>
</x-app-layout>
