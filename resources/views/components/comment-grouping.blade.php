@props(['question', 'grouping' => null, 'history' => collect()])
@php($byId = $question->comments->keyBy('id'))
<div class="mt-4 w-full" data-comment-grouping>
    <h3 class="mb-2 text-lg font-semibold text-gray-800 dark:text-gray-200">{{ __('comments.summary_of_comments') }}</h3>
    @if ($grouping)
        <x-card class="space-y-3">
            <p class="text-sm text-gray-600 dark:text-gray-300" data-grouping-meta>
                {{ __('comments.grouping_meta', ['who' => $grouping->author?->name ?? __('comments.unknown_user'), 'when' => $grouping->created_at->format('Y-m-d H:i'), 'model' => $grouping->provider.' / '.$grouping->model, 'count' => $grouping->comment_count]) }}
            </p>
            @if ($grouping->isStale($question->comments->count()))
                <p class="rounded border border-amber-400 bg-amber-50 px-3 py-2 text-sm text-amber-900" role="status" data-grouping-stale>
                    {{ __('comments.grouping_stale', ['then' => $grouping->comment_count, 'now' => $question->comments->count()]) }}
                </p>
            @endif
            @foreach ($grouping->groups as $group)
                <div class="rounded border border-gray-200 p-3 dark:border-gray-700">
                    <h4 class="font-semibold">{{ $group['title'] ?? '' }}</h4>
                    @if (($group['summary'] ?? '') !== '')
                        <p class="text-sm">{{ $group['summary'] }}</p>
                    @endif
                    @if (! empty($group['comment_ids']))
                        <p class="mt-1 text-xs text-gray-600 dark:text-gray-300">{{ trans_choice('comments.grouping_covers', count($group['comment_ids']), ['count' => count($group['comment_ids'])]) }}</p>
                        <ul class="mt-1 list-disc ps-5 text-sm">
                            @foreach ($group['comment_ids'] as $cid)
                                @if ($byId->has($cid))
                                    <li>{{ \Illuminate\Support\Str::limit(trim(strip_tags($byId[$cid]->content)), 140) }}</li>
                                @endif
                            @endforeach
                        </ul>
                    @endif
                </div>
            @endforeach
            @if ($grouping->suggestion)
                <div>
                    <h4 class="font-semibold">{{ __('comments.grouping_suggestion') }}</h4>
                    <p class="whitespace-pre-wrap text-sm">{{ $grouping->suggestion }}</p>
                </div>
            @endif
        </x-card>
    @else
        <x-empty-state>{{ __('comments.grouping_none_yet') }}</x-empty-state>
    @endif

    @if ($history->count() > 1)
        <div class="mt-3" data-grouping-history>
            <h4 class="text-sm font-semibold text-gray-800 dark:text-gray-200">{{ __('comments.grouping_history') }}</h4>
            <ul class="mt-1 text-sm">
                @foreach ($history as $run)
                    <li>
                        <a class="underline {{ $grouping?->id === $run->id ? 'font-bold' : '' }}" href="{{ route('comment.show', ['question' => $question->id, 'run' => $run->id]) }}">{{ $run->created_at->format('Y-m-d H:i') }}</a>
                        - {{ $run->author?->name ?? __('comments.unknown_user') }} - {{ $run->provider }} / {{ $run->model }}
                    </li>
                @endforeach
            </ul>
        </div>
    @endif
</div>
