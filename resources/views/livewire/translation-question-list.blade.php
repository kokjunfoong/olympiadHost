<!-- resources/views/livewire/question-list.blade.php -->

<div>
    @php
        $sourceLanguage = \App\Support\SourceLanguage::current();
    @endphp
    <div class="mb-4 flex flex-wrap items-center gap-4">
        <span class="font-semibold">{{ $isFinal ? 'Final' : 'Draft' }}</span> <x-help key="translation.final_state" />
        @if ($isFinal)
            @if ($canReopen)
                <form method="POST" action="{{ route('translations.reopenSection', [$translation->id, $section->id]) }}">
                    @csrf
                    <x-button variant="danger" type="submit">{{ __('translation.reopen') }}</x-button> <x-help key="translation.reopen" />
                </form>
            @endif
        @else
            @can('translate', $translation->delegation)
                <form method="POST" action="{{ route('translations.finaliseSection', [$translation->id, $section->id]) }}" data-confirm="{{ __('common.confirm_finalise_section') }}">
                    @csrf
                    <x-button variant="success" type="submit">{{ __('translation.mark_final') }}</x-button> <x-help key="translation.finalise" />
                </form>
            @endcan
        @endif
    </div>
    <div class="overflow-x-auto"><table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
        <thead class="bg-gray-50 dark:bg-gray-700">
            <tr>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider dark:text-gray-400">{{ __('translation.title') }}</th>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider dark:text-gray-400">{{ __('translation.description') }}
                </th>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider dark:text-gray-400">{{ __('translation.status') }} <x-help key="translation.status" /></th>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider dark:text-gray-400">{{ __('translation.actions') }}</th>

            </tr>
        </thead>
        <tbody class="bg-white divide-y divide-gray-200 dark:bg-gray-800 dark:divide-gray-700 dark:text-gray-200">
            @foreach ($frontPages as $frontPage)
                <tr>
                    <td class="px-6 py-4 whitespace-nowrap">{{ $frontPage->title }}</td>
                    <td class="px-6 py-4 whitespace-nowrap">{{ __('translation.front_page') }}</td>
                    <td class="px-6 py-4 whitespace-nowrap">{{ in_array($frontPage->id, $translatedPageIds, true) ? 'Translated' : 'Untranslated' }}</td>
                    <td class="px-6 py-4 whitespace-nowrap">
                        @can('translate', $translation->delegation)
                            <a class="text-blue-600 hover:text-blue-900 dark:text-blue-400" href="{{ route('translations.frontPage', [$translation->id, $section->id, $frontPage->id]) }}">{{ $isFinal ? __('translation.view') : __('translation.update_translation') }}</a>
                        @endcan
                    </td>
                </tr>
            @endforeach
            @forelse ($questions as $question)
                <tr>
                    <td class="px-6 py-4 whitespace-nowrap">{{ $question->title }}</td>
                    <td class="px-6 py-4 whitespace-nowrap">{{ $question->description }}</td>
                    <td class="px-6 py-4 whitespace-nowrap">
                        @php
                            $translation1 = $questionTranslations
                                ->where('question_id', $question->id)
                                ->where('translation_id', $translation->id)
                                ->first();
                        @endphp
                        @if ($translation1)
                            Translated
                            @if (in_array((int) $translation1->id, $outdatedIds, true))
                                <a class="ml-2 text-amber-800 underline dark:text-amber-300" href="{{ route('questions.logs', ['question' => $question->id, 'since' => $translation1->sourceSince()]) }}">{{ __('translation.english_changed', ['source' => $sourceLanguage]) }}</a>
                            @endif
                        @else
                            Untranslated
                        @endif
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap">
                        @can('translate', $translation->delegation)
                        @if ($isFinal)
                            @if ($translation1)
                                <a class="text-blue-600 hover:text-blue-900 dark:text-blue-400" href="{{ route('question-translation.editor', ['questionTranslation' => $translation1->id]) }}">{{ __('translation.view') }}</a>
                            @endif
                        @elseif ($translation1)
                            <button class="text-blue-600 hover:text-blue-900 dark:text-blue-400"
                                wire:click="updateTranslation({{ $question->id }})">
                                {{ __('translation.update_translation') }}
                            </button> <x-help key="translation.update_translation" /><br>
                            @if (in_array((int) $translation1->id, $outdatedIds, true))
                                <form method="POST" action="{{ route('translations.markChecked', $translation1->id) }}" class="inline">
                                    @csrf
                                    <button type="submit" class="text-amber-800 hover:text-amber-950 dark:text-amber-300">{{ __('translation.mark_checked') }}</button>
                                </form><br>
                            @endif
                            <button class="text-red-600 hover:text-red-900"
                                wire:click="deleteTranslation({{ $question->id }})">
                                {{ __('translation.delete_translation') }}
                            </button> <x-help key="translation.delete_translation" />
                        @else
                            <button class="text-green-700 hover:text-green-900 dark:text-green-400 dark:hover:text-green-300"
                                wire:click="createTranslation({{ $question->id }})">
                                {{ __('translation.create_new_translation') }}
                            </button> <x-help key="translation.start_translation" />
                        @endif
                        @endcan
                    </td>
                </tr>
            @empty
                <tr><td colspan="4"><x-empty-state>{{ __('translation.no_questions_found') }}</x-empty-state></td></tr>
            @endforelse
        </tbody>
    </table></div>

</div>
