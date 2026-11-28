<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
            Review AI reading for {{ $student->serialNo }} - Section: {{ $section->title }} <x-help key="moderation.reading_review" />
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white overflow-hidden shadow-xl sm:rounded-lg p-6">
                <p class="text-sm text-gray-600 mb-4">
                    Read by {{ $reading->provider }} / {{ $reading->model }} on {{ $reading->created_at }}.
                    These are suggestions only: check each against the sheet. Nothing is saved until you press Save marks.
                </p>

                <form action="{{ route('moderation.saveMarks', ['delegation_id' => $delegation->id, 'section_id' => $section->id]) }}" method="POST">
                    @csrf
                    <input type="hidden" name="students[]" value="{{ $student->id }}">
                    <input type="hidden" name="reading_id" value="{{ $reading->id }}">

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
                                        @if ($question->max_marks !== null)<div class="text-xs text-gray-500">max {{ $question->max_marks + 0 }}</div>@endif
                                    </td>
                                    <td class="border px-4 py-2 align-top">
                                        @if ($s)
                                            <pre class="whitespace-pre-wrap font-mono text-sm">{{ $s['transcription'] }}</pre>
                                            @if ($s['reasoning'] !== '')<p class="text-xs text-gray-500 mt-1">{{ $s['reasoning'] }}</p>@endif
                                        @else
                                            <span class="text-xs text-gray-500">{{ __('moderation.not_read_by_the_ai') }}</span>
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

                    <div class="mt-4 flex items-center gap-4">
                        <button type="submit" class="bg-blue-500 hover:bg-blue-700 text-black font-bold py-2 px-4 rounded">{{ __('moderation.save_marks') }}</button>
                        <x-help key="moderation.reading_save" />
                        <a href="{{ route('moderation.show', [$delegation->id, $section->id]) }}" class="text-sm underline">{{ __('moderation.back_without_saving') }}</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-app-layout>
