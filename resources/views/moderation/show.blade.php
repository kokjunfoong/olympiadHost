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
                    $canRead = $canEdit && app(\App\Ai\Contracts\AiClient::class)->available('answer_reading');
                @endphp
                <div class="mb-4 flex flex-wrap items-center gap-4">
                    <span class="font-semibold">{{ __('moderation.status_line', ['state' => __('moderation.state_'.$state)]) }}</span> <x-help key="moderation.state" />
                    @if (! $canEdit && $state !== 'open')
                        <span class="text-sm text-gray-600">{{ __('moderation.marks_are_locked') }}</span>
                    @endif
                    @if ($state === 'open' && ($review?->review_status === 'sent_back'))
                        <span class="text-sm text-red-700" data-review-reason>{{ __('moderation.sent_back_by_reviewer', ['reason' => $review->review_reason]) }}</span>
                    @endif
                    @if ($state === 'submitted')
                        <span class="text-sm text-gray-600" data-review-state>{{ $review?->review_status === 'approved' ? 'Approved by the reviewer, ready for moderation.' : 'Awaiting review.' }}</span>
                    @endif
                    @can('review', $delegation)
                        @if ($state === 'submitted' && $review?->review_status !== 'approved')
                            <form method="POST" action="{{ route('moderation.approve', [$delegation->id, $section->id]) }}">
                                @csrf
                                <button type="submit" class="bg-green-500 hover:bg-green-700 text-black font-bold py-2 px-4 rounded">{{ __('moderation.approve_marks') }}</button>
                            </form>
                            <form method="POST" action="{{ route('moderation.sendBack', [$delegation->id, $section->id]) }}" class="flex items-center gap-2">
                                @csrf
                                <input type="text" name="reason" required minlength="3" maxlength="250" placeholder="{{ __('moderation.reason_for_sending_back') }}" class="form-input">
                                <button type="submit" class="bg-red-500 hover:bg-red-700 text-black font-bold py-2 px-4 rounded">{{ __('moderation.send_back') }}</button>
                            </form>
                        @endif
                    @endcan
                    @can('grade', $delegation)
                        @if ($state === 'open')
                            <form method="POST" action="{{ route('moderation.submit', [$delegation->id, $section->id]) }}" data-confirm="Submit these marks for moderation? You will not be able to change them afterwards.">
                                @csrf
                                <button type="submit" class="bg-green-500 hover:bg-green-700 text-black font-bold py-2 px-4 rounded">{{ __('moderation.submit_for_moderation') }}</button> <x-help key="moderation.submit" />
                            </form>
                        @endif
                        @if (auth()->user()->hasPermissionIn('manage-exam', $delegation))
                            @if ($state === 'submitted' && $review?->review_status === 'approved')
                                <form method="POST" action="{{ route('moderation.moderate', [$delegation->id, $section->id]) }}">
                                    @csrf
                                    <button type="submit" class="bg-green-500 hover:bg-green-700 text-black font-bold py-2 px-4 rounded">{{ __('moderation.finalise_and_lock') }}</button> <x-help key="moderation.finalise" />
                                </form>
                            @endif
                            @if ($state !== 'open')
                                <form method="POST" action="{{ route('moderation.unlock', [$delegation->id, $section->id]) }}" class="flex items-center gap-2">
                                    @csrf
                                    <input type="text" name="reason" required minlength="3" maxlength="250" placeholder="{{ __('moderation.reason_for_unlocking') }}" class="form-input">
                                    <button type="submit" class="bg-red-500 hover:bg-red-700 text-black font-bold py-2 px-4 rounded">{{ __('moderation.unlock') }}</button> <x-help key="moderation.unlock" />
                                </form>
                            @endif
                        @endif
                    @endcan
                </div>
                @error('reason')<p class="mb-2 text-sm text-red-600">{{ $message }}</p>@enderror
                @if ($canRead)
                    <x-ai-warning />
                    {{-- One form for every row's "Read answer sheet" button; each button sets its own action. --}}
                    <form id="read-sheet" method="POST" action="#" class="mb-4 flex items-center gap-4">
                        @csrf
                        <x-ai-model-picker feature="answer_reading" name="choice" />
                        <span class="text-sm text-gray-600">{{ __('moderation.ai_reads_note') }} <x-help key="moderation.read_sheet_intro" /></span>
                    </form>
                @endif
                <form
                    action="{{ route('moderation.saveMarks', ['delegation_id' => $delegation->id, 'section_id' => $section->id]) }}"
                    method="POST">
                    @csrf

                    <table class="table-auto w-full">
                        <thead>
                            <tr>
                                <th class="border px-4 py-2">{{ __('moderation.serial_number') }} <x-help key="moderation.serial" /></th>
                                @foreach ($questions as $question)
                                    <th class="border px-4 py-2">{{ $question->title }}@if ($question->max_marks !== null) <span class="text-xs text-gray-500">{{ __('moderation.max_in_brackets', ['max' => $question->max_marks + 0]) }}</span>@endif <x-help key="moderation.question_marks" /></th>
                                @endforeach
                                <th class="border px-4 py-2">{{ __('moderation.total_marks') }} <x-help key="moderation.total" /></th>
                                @if ($canRead)
                                    <th class="border px-4 py-2">{{ __('moderation.answer_sheet') }} <x-help key="moderation.read_sheet" /></th>
                                @endif
                                <th class="border px-4 py-2">{{ __('moderation.select') }} <x-help key="moderation.select" /></th>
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
                                                step="0.5" min="0"
                                                @if ($question->max_marks !== null) max="{{ $question->max_marks + 0 }}" @endif
                                                @disabled(! $canEdit)
                                                class="form-input w-full">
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
                                                    class="text-blue-600 underline text-sm">{{ __('moderation.read_answer_sheet') }}</button>
                                            @else
                                                <span class="text-xs text-gray-500">{{ __('moderation.no_sheet_uploaded') }}</span>
                                            @endif
                                        </td>
                                    @endif

                                    <td class="border px-4 py-2">
                                        <input type="checkbox" name="students[]" value="{{ $student->id }}" @disabled(! $canEdit)>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>

                    @if ($canEdit)
                    <div class="mt-4">
                        <button type="submit"
                            class="bg-blue-500 hover:bg-blue-700 text-black font-bold py-2 px-4 rounded">
                            {{ __('moderation.save_marks_2') }}
                        </button> <x-help key="moderation.save_marks" />
                    </div>
                    @endif
                </form>

                @if ($events->isNotEmpty())
                    <h3 class="mt-6 font-semibold">{{ __('moderation.moderation_history') }} <x-help key="moderation.history" /></h3>
                    <ul class="text-sm text-gray-700">
                        @foreach ($events as $event)
                            <li>{{ $event->created_at }}: {{ $event->actor_name ?? __('common.a_removed_user') }} @if ($event->action === 'moderation.review'){{ $event->after['review'] === 'approved' ? __('moderation.event_approved') : __('moderation.event_sent_back') }}@else {{ __('moderation.event_moved', ['from' => __('moderation.state_'.$event->before['state']), 'to' => __('moderation.state_'.$event->after['state'])]) }}@endif @if ($event->reason) ({{ $event->reason }})@endif</li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
