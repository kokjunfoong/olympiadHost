<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="__('common.heading_moderation_for', ['delegation' => $delegation->label, 'section' => $section->title])" />
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="bg-white overflow-hidden shadow-xl sm:rounded-lg p-6 dark:bg-gray-800 dark:text-gray-200">
                @php
                    $canRead = $canEdit && app(\App\Ai\Contracts\AiClient::class)->available('answer_reading');
                @endphp
                <div class="mb-4 flex flex-wrap items-center gap-4">
                    <span class="font-semibold">{{ __('moderation.status_line', ['state' => __('moderation.state_'.$state)]) }}</span> <x-help key="moderation.state" />
                    @if (! $canEdit && $state !== 'open')
                        <span class="text-sm text-gray-600 dark:text-gray-300">{{ __('moderation.marks_are_locked') }}</span>
                    @endif
                    @if ($state === 'open' && ($review?->review_status === 'sent_back'))
                        <span class="text-sm text-red-700 dark:text-red-300" data-review-reason>{{ __('moderation.sent_back_by_reviewer', ['reason' => $review->review_reason]) }}</span>
                    @endif
                    @if ($state === 'submitted')
                        <span class="text-sm text-gray-600 dark:text-gray-300" data-review-state>{{ $review?->review_status === 'approved' ? __('moderation.review_approved_ready') : __('moderation.review_awaiting') }}</span>
                    @endif
                    @can('review', $delegation)
                        @if ($state === 'submitted' && $review?->review_status !== 'approved')
                            <form method="POST" action="{{ route('moderation.approve', [$delegation->id, $section->id]) }}">
                                @csrf
                                <x-button variant="success" type="submit">{{ __('moderation.approve_marks') }}</x-button>
                            </form>
                            <form method="POST" action="{{ route('moderation.sendBack', [$delegation->id, $section->id]) }}" class="flex items-center gap-2">
                                @csrf
                                <input type="text" name="reason" required minlength="3" maxlength="250" placeholder="{{ __('moderation.reason_for_sending_back') }}" class="form-input min-w-0 flex-1">
                                <x-button variant="danger" type="submit">{{ __('moderation.send_back') }}</x-button>
                            </form>
                        @endif
                    @endcan
                    @can('grade', $delegation)
                        @if ($state === 'open')
                            <form method="POST" action="{{ route('moderation.submit', [$delegation->id, $section->id]) }}" data-confirm="{{ __('common.confirm_submit_marks') }}">
                                @csrf
                                <x-button variant="success" type="submit">{{ __('moderation.submit_for_moderation') }}</x-button> <x-help key="moderation.submit" />
                            </form>
                        @endif
                        @if (auth()->user()->hasPermissionIn('manage-exam', $delegation))
                            @if ($state === 'submitted' && $review?->review_status === 'approved')
                                <form method="POST" action="{{ route('moderation.moderate', [$delegation->id, $section->id]) }}">
                                    @csrf
                                    <x-button variant="success" type="submit">{{ __('moderation.finalise_and_lock') }}</x-button> <x-help key="moderation.finalise" />
                                </form>
                            @endif
                            @if (in_array($state, ['submitted', 'moderated'], true))
                                <form method="POST" action="{{ route('moderation.unlock', [$delegation->id, $section->id]) }}" class="flex items-center gap-2">
                                    @csrf
                                    <input type="text" name="reason" required minlength="3" maxlength="250" placeholder="{{ __('moderation.reason_for_unlocking') }}" class="form-input">
                                    <x-button variant="danger" type="submit">{{ __('moderation.unlock') }}</x-button> <x-help key="moderation.unlock" />
                                </form>
                            @endif
                        @endif
                    @endcan
                </div>
                @error('reason')<p class="mb-2 text-sm font-medium text-red-700 dark:text-red-300">{{ $message }}</p>@enderror
                @if ($canRead)
                    <x-ai-warning />
                    {{-- One form for every row's "Read answer sheet" button; each button sets its own action. --}}
                    <form id="read-sheet" method="POST" action="#" class="mb-4 flex flex-col items-start gap-2 sm:flex-row sm:flex-wrap sm:items-center sm:gap-4">
                        @csrf
                        <x-ai-model-picker feature="answer_reading" name="choice" />
                        <span class="min-w-0 text-sm text-gray-600 dark:text-gray-300">{{ __('moderation.ai_reads_note') }} <x-help key="moderation.read_sheet_intro" /></span>
                    </form>
                @endif
                <form
                    action="{{ route('moderation.saveMarks', ['delegation_id' => $delegation->id, 'section_id' => $section->id]) }}"
                    method="POST">
                    @csrf

                    <div class="overflow-x-auto">
<table class="table-auto w-full">
                        <thead>
                            <tr>
                                <th class="border px-4 py-2">{{ __('moderation.serial_number') }} <x-help key="moderation.serial" /></th>
                                @foreach ($questions as $question)
                                    <th class="border px-4 py-2">{{ $question->title }}@if ($question->max_marks !== null) <span class="text-xs text-gray-500 dark:text-gray-400">{{ __('moderation.max_in_brackets', ['max' => $question->max_marks + 0]) }}</span>@endif <x-help key="moderation.question_marks" /></th>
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
                                            @if ($question->max_marks === null)
                                                <span class="text-xs text-amber-700 dark:text-amber-300">{{ __('moderation.set_max_first') }}</span>
                                            @else
                                            <input type="number" name="marks[{{ $student->id }}][{{ $question->id }}]"
                                                value="{{ old('marks.'.$student->id.'.'.$question->id, $marks[$student->id.'.'.$question->id] ?? 0) }}"
                                                step="0.5" min="0" max="{{ $question->max_marks + 0 }}"
                                                @disabled(! $canEdit)
                                                @error('marks.'.$student->id.'.'.$question->id) aria-invalid="true" @enderror
                                                class="form-input w-full min-w-[4.5rem] disabled:cursor-not-allowed disabled:bg-gray-100 disabled:text-gray-500 disabled:opacity-70 dark:disabled:bg-gray-700 dark:disabled:text-gray-400 @error('marks.'.$student->id.'.'.$question->id) border-red-600 @enderror">
                                            @endif
                                            @error('marks.'.$student->id.'.'.$question->id)<p class="mt-1 text-xs font-medium text-red-700 dark:text-red-300">{{ $message }}</p>@enderror
                                        </td>

                                        @php
                                        $totalMarks += $marks[$student->id.'.'.$question->id] ?? 0;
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
                                                    class="text-blue-600 underline text-sm dark:text-blue-400">{{ __('moderation.read_answer_sheet') }}</button>
                                            @else
                                                <span class="text-xs text-gray-500 dark:text-gray-400">{{ __('moderation.no_sheet_uploaded') }}</span>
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
</div>

                    @if ($canEdit)
                    <div class="mt-4">
                        <x-button variant="primary" type="submit">
                            {{ __('moderation.save_marks_2') }}
                        </x-button> <x-help key="moderation.save_marks" />
                    </div>
                    @endif
                </form>

                @if ($events->isNotEmpty())
                    <h3 class="mt-6 font-semibold">{{ __('moderation.moderation_history') }} <x-help key="moderation.history" /></h3>
                    <ul class="text-sm text-gray-700 dark:text-gray-300">
                        @foreach ($events as $event)
                            @php($what = $event->action === 'moderation.review'
                                ? ($event->after['review'] === 'approved' ? __('moderation.event_approved') : __('moderation.event_sent_back'))
                                : __('moderation.event_moved', ['from' => __('moderation.state_'.$event->before['state']), 'to' => __('moderation.state_'.$event->after['state'])]))
                            <li>{{ $event->created_at }}: {{ trim(($event->actor_name ?? __('common.a_removed_user')).' '.$what.($event->reason ? ' ('.$event->reason.')' : '')) }}</li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
