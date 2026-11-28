<x-app-layout>
    <x-slot name="header">
        <x-page-header>{{ __('common.heading_review_reading', ['serial' => $student->serialNo, 'section' => $section->title]) }} <x-help key="moderation.reading_review" /></x-page-header>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="bg-white overflow-hidden shadow-xl sm:rounded-lg p-6 dark:bg-gray-800 dark:text-gray-200">
                <p class="text-sm text-gray-600 mb-4 dark:text-gray-300">
                    {{ __('moderation.read_by', ['provider' => $reading->provider, 'model' => $reading->model, 'when' => $reading->created_at]) }}
                    {{ __('moderation.suggestions_only') }}
                </p>

                <form action="{{ route('moderation.saveMarks', ['delegation_id' => $delegation->id, 'section_id' => $section->id]) }}" method="POST">
                    @csrf
                    <input type="hidden" name="students[]" value="{{ $student->id }}">
                    <input type="hidden" name="reading_id" value="{{ $reading->id }}">

                    <div class="overflow-x-auto">
<table class="table-auto w-full">
                        <thead>
                            <tr>
                                <th class="border px-4 py-2">{{ __('moderation.question') }}</th>
                                <th class="border px-4 py-2">{{ __('moderation.transcription') }} <x-help key="moderation.reading_transcription" /></th>
                                <th class="border px-4 py-2">{{ __('moderation.confidence') }} <x-help key="moderation.reading_confidence" /></th>
                                <th class="border px-4 py-2">{{ __('moderation.current') }}</th>
                                <th class="border px-4 py-2">{{ __('moderation.mark') }} <x-help key="moderation.reading_mark" /></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($questions as $question)
                                @php($s = $suggestions[$question->id] ?? null)
                                <tr>
                                    <td class="border px-4 py-2 align-top">
                                        {{ $question->title }}
                                        @if ($question->max_marks !== null)<div class="text-xs text-gray-500 dark:text-gray-400">{{ __('moderation.max_plain', ['max' => $question->max_marks + 0]) }}</div>@endif
                                    </td>
                                    <td class="border px-4 py-2 align-top">
                                        @if ($s)
                                            <pre class="whitespace-pre-wrap font-mono text-sm">{{ $s['transcription'] }}</pre>
                                            @if ($s['reasoning'] !== '')<p class="text-xs text-gray-500 mt-1 dark:text-gray-400">{{ $s['reasoning'] }}</p>@endif
                                        @else
                                            <span class="text-xs text-gray-500 dark:text-gray-400">{{ __('moderation.not_read_by_the_ai') }}</span>
                                        @endif
                                    </td>
                                    <td class="border px-4 py-2 align-top">{{ $s && $s['confidence'] !== null ? round($s['confidence'] * 100).'%' : '-' }}</td>
                                    <td class="border px-4 py-2 align-top">{{ $student->getMarksForQuestion($student->id, $question->id) ?? '-' }}</td>
                                    <td class="border px-4 py-2 align-top">
                                        <input type="number" name="marks[{{ $student->id }}][{{ $question->id }}]"
                                            value="{{ $s['suggested_mark'] ?? '' }}" step="0.5" min="0"
                                            @if ($question->max_marks !== null) max="{{ $question->max_marks + 0 }}" @endif
                                            class="form-input w-24">
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
</div>

                    <div class="mt-4 flex items-center gap-4">
                        <x-button variant="primary" type="submit">{{ __('moderation.save_marks') }}</x-button>
                        <x-help key="moderation.reading_save" />
                        <a href="{{ route('moderation.show', [$delegation->id, $section->id]) }}" class="text-sm underline">{{ __('moderation.back_without_saving') }}</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-app-layout>
