<!-- resources/views/livewire/question-list.blade.php -->

<div>
    <div class="mb-4 flex flex-wrap items-center gap-4">
        <span class="font-semibold">{{ $isFinal ? 'Final' : 'Draft' }}</span> <x-help key="translation.final_state" />
        @if ($isFinal)
            @if ($canReopen)
                <form method="POST" action="{{ route('translations.reopenSection', [$translation->id, $section->id]) }}">
                    @csrf
                    <button type="submit" class="bg-red-500 hover:bg-red-700 text-black font-bold py-2 px-4 rounded">{{ __('translation.reopen') }}</button> <x-help key="translation.reopen" />
                </form>
            @endif
        @else
            @can('translate', $translation->delegation)
                <form method="POST" action="{{ route('translations.finaliseSection', [$translation->id, $section->id]) }}" data-confirm="Mark this translation final? It becomes read-only until the host or your leader reopens it.">
                    @csrf
                    <button type="submit" class="bg-green-500 hover:bg-green-700 text-black font-bold py-2 px-4 rounded">{{ __('translation.mark_final') }}</button> <x-help key="translation.finalise" />
                </form>
            @endcan
        @endif
    </div>
    <div class="overflow-x-auto"><table class="min-w-full divide-y divide-gray-200">
        <thead class="bg-gray-50">
            <tr>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('translation.title') }}</th>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('translation.description') }}
                </th>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('translation.status') }} <x-help key="translation.status" /></th>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('translation.actions') }}</th>

            </tr>
        </thead>
        <tbody class="bg-white divide-y divide-gray-200">
            @foreach ($questions as $question)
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
                        @else
                            Untranslated
                        @endif
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap">
                        @can('translate', $translation->delegation)
                        @if ($isFinal)
                            @if ($translation1)
                                <a class="text-blue-600 hover:text-blue-900" href="{{ route('question-translation.editor', ['questionTranslation' => $translation1->id]) }}">{{ __('translation.view') }}</a>
                            @endif
                        @elseif ($translation1)
                            <button class="text-blue-600 hover:text-blue-900"
                                wire:click="updateTranslation({{ $question->id }})">
                                {{ __('translation.update_translation') }}
                            </button> <x-help key="translation.update_translation" /><br>
                            <button class="text-red-600 hover:text-red-900"
                                wire:click="deleteTranslation({{ $question->id }})">
                                {{ __('translation.delete_translation') }}
                            </button> <x-help key="translation.delete_translation" />
                        @else
                            <button class="text-green-600 hover:text-green-900"
                                wire:click="createTranslation({{ $question->id }})">
                                {{ __('translation.create_new_translation') }}
                            </button> <x-help key="translation.start_translation" />
                        @endif
                        @endcan
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table></div>

</div>
