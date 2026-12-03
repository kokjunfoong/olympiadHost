<div x-data="{ open: new URLSearchParams(location.search).has('help-chat') }" @open-help-chat.window="open = true" @keydown.escape.window="open = false" class="flex items-center">
    <button type="button" @click="open = true" aria-label="{{ __('ai.help_chat') }}" :aria-expanded="open.toString()"
        class="inline-flex items-center gap-1 rounded-md px-2 py-1 text-sm text-gray-600 hover:text-gray-800 dark:text-gray-400 dark:hover:text-gray-200 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">
        <svg class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
            <path fill-rule="evenodd" d="M18 10c0 3.866-3.582 7-8 7a8.84 8.84 0 01-4.083-.98L2 17l1.338-3.123C2.493 12.767 2 11.434 2 10c0-3.866 3.582-7 8-7s8 3.134 8 7z" clip-rule="evenodd" />
        </svg>
        <span class="hidden md:inline">{{ __('ai.help') }}</span>
    </button>

    <div x-show="open" x-cloak style="display: none;" class="fixed inset-0 z-40 bg-black/30" @click="open = false"></div>
    <aside x-show="open" x-cloak style="display: none;" role="dialog" aria-modal="true" aria-labelledby="help-chat-title"
        class="fixed inset-y-0 right-0 z-50 flex w-full max-w-md flex-col bg-white shadow-xl dark:bg-gray-800 dark:text-gray-200">
        <div class="flex items-center justify-between border-b px-4 py-3 dark:border-gray-700">
            <h2 id="help-chat-title" class="mb-0 text-lg font-semibold text-gray-800 dark:text-gray-200">
                {{ __('ai.how_do_i_use_this') }} <x-help key="help_chat.panel" />
            </h2>
            <button type="button" @click="open = false" aria-label="{{ __('ai.close') }}" class="text-gray-500 hover:text-gray-700 dark:text-gray-400">&times;</button>
        </div>

        <div class="flex-1 space-y-3 overflow-y-auto px-4 py-3 text-sm" aria-live="polite">
            @forelse ($history as $turn)
                @if ($turn['role'] === 'user')
                    <div class="ml-8 whitespace-pre-wrap rounded-lg bg-indigo-50 px-3 py-2 text-gray-800 dark:bg-indigo-900/40 dark:text-gray-100">{{ $turn['text'] }}</div>
                @else
                    <div class="mr-8 rounded-lg bg-gray-100 px-3 py-2 text-gray-800 dark:bg-gray-700 dark:text-gray-100">{!! \App\Ai\HelpChat\ReplyFormatter::toHtml($turn['text']) !!}</div>
                @endif
            @empty
                <p class="text-gray-500 dark:text-gray-400">{{ __('ai.ask_how_to_do_something') }}</p>
            @endforelse
            @if ($notice)
                <p class="rounded bg-yellow-50 px-3 py-2 text-yellow-800">{{ $notice }}</p>
            @endif
        </div>

        <form wire:submit="ask" class="space-y-2 border-t px-4 py-3 dark:border-gray-700">
            <x-ai-warning />
            @if ($models->count() > 1)
                <label class="inline-flex max-w-full flex-wrap items-center gap-2 text-xs text-gray-600 dark:text-gray-300">
                    <span>{{ __('ai.model') }}</span>
                    <select wire:model="model" class="min-w-0 max-w-full rounded border-gray-300 text-xs dark:border-gray-600">
                        @foreach ($models as $row)
                            @php
                                $key = $row->provider.'|'.$row->model;
                                $marks = array_filter([$key === $userKey ? __('ai.your_default') : null, $key === $globalKey ? __('ai.global_default') : null]);
                            @endphp
                            <option value="{{ $key }}">{{ ($adapters[$row->provider] ?? $row->provider).' / '.$row->model }}{{ $marks === [] ? '' : ' ('.implode(', ', $marks).')' }}</option>
                        @endforeach
                    </select>
                    <x-help key="help_chat.model" />
                </label>
            @endif
            @if ($models->isNotEmpty())
                <span class="inline-flex flex-wrap items-center gap-2">
                    <button type="button" wire:click="setDefault" class="text-xs text-gray-500 hover:text-gray-700 dark:text-gray-400">{{ __('ai.set_as_my_default') }}</button>
                    <button type="button" wire:click="clearDefault" class="text-xs text-gray-500 hover:text-gray-700 dark:text-gray-400">{{ __('ai.use_global_default') }}</button>
                </span>
                @if ($staleDefault)
                    <p class="text-xs text-amber-800 dark:text-amber-200">{{ __('ai.default_no_longer_offered') }}</p>
                @endif
            @endif
            <textarea wire:model="message" rows="3" maxlength="{{ config('ai.help_chat.max_chars') }}" aria-label="{{ __('ai.your_question') }}"
                class="w-full rounded border-gray-300 text-sm dark:bg-gray-900 dark:text-gray-100 dark:border-gray-600"
                @keydown.enter="if (! $event.shiftKey) { $event.preventDefault(); $wire.ask(); }"></textarea>
            <div class="flex items-center justify-between">
                <span>
                    <button type="button" wire:click="clear" class="text-xs text-gray-500 hover:text-gray-700 dark:text-gray-400">{{ __('ai.clear') }}</button>
                    <x-help key="help_chat.clear" />
                </span>
                <button type="submit" wire:loading.attr="disabled" class="rounded-lg bg-indigo-600 px-4 py-1.5 text-sm font-semibold text-white hover:bg-indigo-700 disabled:opacity-50">
                    <span wire:loading.remove wire:target="ask">{{ __('ai.ask') }}</span>
                    <span wire:loading wire:target="ask">{{ __('ai.thinking') }}</span>
                </button>
            </div>
        </form>
    </aside>
</div>
