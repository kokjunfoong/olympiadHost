<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
            Moderation for {{ $delegation->name }} Students - Section: {{ $section->title }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white overflow-hidden shadow-xl sm:rounded-lg p-6">
                @php
                    $canRead = auth()->user()->can('grade', $delegation) && app(\App\Ai\Contracts\AiClient::class)->available('answer_reading');
                @endphp
                @if ($canRead)
                    {{-- One form for every row's "Read answer sheet" button; each button sets its own action. --}}
                    <form id="read-sheet" method="POST" action="#" class="mb-4 flex items-center gap-4">
                        @csrf
                        <x-ai-model-picker feature="answer_reading" name="choice" />
                        <span class="text-sm text-gray-600">AI reads a student's scanned sheet and suggests marks; nothing is saved until you submit them. <x-help key="moderation.read_sheet_intro" /></span>
                    </form>
                @endif
                <form
                    action="{{ route('moderation.saveMarks', ['delegation_id' => $delegation->id, 'section_id' => $section->id]) }}"
                    method="POST">
                    @csrf

                    <table class="table-auto w-full">
                        <thead>
                            <tr>
                                <th class="border px-4 py-2">Serial Number <x-help key="moderation.serial" /></th>
                                @foreach ($questions as $question)
                                    <th class="border px-4 py-2">{{ $question->title }}@if ($question->max_marks !== null) <span class="text-xs text-gray-500">(max {{ $question->max_marks + 0 }})</span>@endif <x-help key="moderation.question_marks" /></th>
                                @endforeach
                                <th class="border px-4 py-2">Total Marks <x-help key="moderation.total" /></th>
                                @if ($canRead)
                                    <th class="border px-4 py-2">Answer sheet <x-help key="moderation.read_sheet" /></th>
                                @endif
                                <th class="border px-4 py-2">Select <x-help key="moderation.select" /></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($students as $student)
                                <tr x-data @input="$el.querySelector('input[type=checkbox]').checked = true">
                                    <td class="border px-4 py-2">{{ $student->serialNo }}</td>

                                    @php
                                        $totalMarks = 0;
                                    @endphp

                                    @foreach ($questions as $question)
                                        <td class="border px-4 py-2">
                                            <!-- Display the current marks for this student-question combination -->
                                            <input type="number" name="marks[{{ $student->id }}][{{ $question->id }}]"
                                                value="{{ $student->getMarksForQuestion($student->id, $question->id) ?? 0 }}"
                                                step="0.5" class="form-input w-full">
                                        </td>

                                        @php
                                        $totalMarks += $student->getMarksForQuestion($student->id, $question->id);
                                        @endphp

                                    @endforeach

                                    <td class="border px-4 py-2" data-total>
                                        {{ $totalMarks }}
                                    </td>

                                    @if ($canRead)
                                        <td class="border px-4 py-2">
                                            @if ($sheet = $sheets[$student->id] ?? null)
                                                <button type="submit" form="read-sheet"
                                                    formaction="{{ route('moderation.readSheet', ['delegation_id' => $delegation->id, 'section_id' => $section->id, 'submission' => $sheet->id]) }}"
                                                    class="text-blue-600 underline text-sm">Read answer sheet</button>
                                            @else
                                                <span class="text-xs text-gray-500">No sheet uploaded</span>
                                            @endif
                                        </td>
                                    @endif

                                    <td class="border px-4 py-2">
                                        <input type="checkbox" name="students[]" value="{{ $student->id }}">
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>

                    @can('grade', $delegation)
                    <div class="mt-4">
                        <button type="submit"
                            class="bg-blue-500 hover:bg-blue-700 text-black font-bold py-2 px-4 rounded">
                            Save Marks
                        </button> <x-help key="moderation.save_marks" />
                    </div>
                    @endcan
                </form>
            </div>
        </div>
    </div>
</x-app-layout>
