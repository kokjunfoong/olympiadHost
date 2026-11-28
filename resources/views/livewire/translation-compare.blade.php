<div class="space-y-3 rounded-lg bg-gray-700 p-4 text-gray-100" x-data="{ open: {{ $columns ? 'true' : 'false' }} }">
    <button type="button" @click="open = ! open" :aria-expanded="open.toString()" aria-controls="compare-panel"
        class="inline-flex items-center gap-2 rounded-full bg-indigo-500 px-4 py-2 font-bold text-white hover:bg-indigo-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-white">
        {{ __('translation.compare_models') }}
    </button>
    <x-help key="translation.compare" />

    <div id="compare-panel" x-show="open" x-cloak style="display: none;" class="space-y-3">
        <x-ai-warning />
        @if ($allowed->count() < 2)
            <p class="text-sm">{{ __('translation.comparing_needs_at_least_two') }}</p>
        @else
            <form wire:submit="start" class="space-y-2">
                <fieldset class="space-y-1">
                    <legend class="text-sm">{{ __('translation.pick_models', ['max' => $max]) }} <x-help key="translation.compare_models" /></legend>
                    @foreach ($allowed as $row)
                        <label class="flex items-center gap-2 text-sm">
                            <input type="checkbox" wire:model="selected" value="{{ $row->provider.'|'.$row->model }}" class="rounded">
                            <span>{{ ($adapters[$row->provider] ?? $row->provider).' / '.$row->model }}</span>
                        </label>
                    @endforeach
                </fieldset>
                <button type="submit" wire:loading.attr="disabled" @disabled($queue !== [])
                    class="rounded-full bg-blue-500 px-4 py-2 font-bold text-black hover:bg-blue-600 disabled:opacity-50">
                    {{ __('translation.run_comparison') }}
                </button>
            </form>
        @endif

        <div aria-live="polite" @if ($queue !== []) wire:poll.250ms="step" @endif>
            @if ($notice)
                <p class="rounded bg-yellow-50 px-3 py-2 text-sm text-yellow-800">{{ $notice }}</p>
            @endif

            @if ($columns)
                <p class="text-sm">
                    @if ($queue !== [])
                        {{ __('translation.running_model', ['n' => count(array_filter($columns, fn ($c) => $c['status'] !== 'waiting')) + 1, 'total' => count($columns)]) }}
                    @else
                        {{ __('translation.comparison_finished') }}
                    @endif
                </p>
                <div class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-3">
                    @foreach ($columns as $i => $c)
                        <section class="flex flex-col rounded bg-gray-900 p-3" aria-label="{{ $c['label'] }}">
                            <h4 class="font-semibold">{{ $c['label'] }}</h4>
                            <dl class="mb-2 text-xs text-gray-300">
                                @if ($c['status'] === 'waiting')
                                    <dd>{{ __('translation.waiting') }}</dd>
                                @elseif ($c['status'] === 'failed')
                                    <dd>{{ __('translation.failed') }}</dd>
                                @elseif ($c['status'] === 'done')
                                    <dd>{{ __('translation.compare_time', ['seconds' => number_format($c['ms'] / 1000, 1)]) }}</dd>
                                    <dd>{{ __('translation.compare_tokens', ['in' => $c['in'], 'out' => $c['out']]) }}</dd>
                                    <dd>{{ __('translation.compare_cost', ['cost' => $c['cost'] === null ? __('translation.not_priced') : '$'.number_format($c['cost'], 4)]) }}</dd>
                                @endif
                                @if ($queue !== [] && $c['status'] === 'waiting' && ($queue[0] ?? null) === $c['key'])
                                    <dd class="text-yellow-300">{{ __('translation.running_now') }}</dd>
                                @endif
                            </dl>
                            @if ($c['note'])
                                <p class="mb-2 text-xs text-yellow-300">{{ $c['note'] }}</p>
                            @endif
                            @if ($c['status'] === 'done')
                                <div class="mb-2 max-h-64 flex-1 overflow-y-auto whitespace-pre-wrap break-words rounded bg-black p-2 text-sm [&_p]:mb-1">{!! \App\Support\RichText::clean($c['text']) !!}</div>
                                <button type="button" wire:click="use({{ $i }})"
                                    class="self-start rounded-full bg-green-500 px-3 py-1 text-sm font-bold text-black hover:bg-green-400">
                                    {{ __('translation.use_this_one') }}
                                </button>
                            @endif
                        </section>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</div>
