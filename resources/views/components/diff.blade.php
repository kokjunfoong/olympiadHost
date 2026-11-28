@php($rows = $result['rows'])
@if (! $result['changed'])
    <p class="text-sm italic text-gray-500 dark:text-gray-400">{{ __('common.no_text_change_formatting_only') }}</p>
@else
    <div class="overflow-x-auto rounded border border-gray-200 dark:border-gray-700 text-xs sm:text-sm font-mono leading-5">
        <div class="min-w-max">
            @foreach ($rows as $row)
                @if ($row['type'] === 'skip')
                    <div class="px-3 py-0.5 bg-gray-100 dark:bg-gray-800 text-gray-500 dark:text-gray-400 select-none">… {{ $row['text'] }} unchanged {{ \Illuminate\Support\Str::plural('line', $row['text']) }}</div>
                @else
                    @php($add = $row['type'] === 'add')
                    @php($del = $row['type'] === 'del')
                    <div class="flex whitespace-pre-wrap {{ $add ? 'bg-green-50 dark:bg-green-950 text-green-900 dark:text-green-200' : ($del ? 'bg-red-50 dark:bg-red-950 text-red-900 dark:text-red-200' : 'text-gray-700 dark:text-gray-300') }}">
                        <span class="w-6 shrink-0 text-center select-none {{ $add ? 'text-green-700 dark:text-green-400' : ($del ? 'text-red-700 dark:text-red-400' : 'text-gray-400') }}">{{ $add ? '+' : ($del ? '−' : ' ') }}</span>
                        <span class="pr-3 break-words">@if ($row['segments'])@foreach ($row['segments'] as $seg)@if ($seg['changed'])<mark class="rounded px-0.5 {{ $add ? 'bg-green-200 dark:bg-green-800 text-green-950 dark:text-green-50' : 'bg-red-200 dark:bg-red-800 text-red-950 dark:text-red-50' }}">{{ $seg['text'] }}</mark>@else{{ $seg['text'] }}@endif@endforeach @else{{ $row['text'] === '' ? ' ' : $row['text'] }}@endif</span>
                    </div>
                @endif
            @endforeach
        </div>
    </div>
@endif
