@props(['key'])
@php
    $text = \Illuminate\Support\Facades\Lang::has('help.'.$key, 'en') ? trans('help.'.$key) : null;
    if (! is_string($text)) {
        // A missing key must never take a page down in production, but tests have to catch it.
        if (app()->runningUnitTests()) {
            throw new \InvalidArgumentException("Missing help text: help.{$key}");
        }
        \Illuminate\Support\Facades\Log::warning("Missing help text: help.{$key}");
        $text = null;
    }
    $tipId = 'help-'.\Illuminate\Support\Str::slug(str_replace('.', '-', $key)).'-'.\Illuminate\Support\Str::random(5);
@endphp
@if ($text !== null)
    <span
        x-data="{
            open: false,
            top: 0,
            left: 0,
            place() {
                this.$nextTick(() => requestAnimationFrame(() => {
                    if (! this.open) return;
                    const b = this.$refs.btn.getBoundingClientRect();
                    const t = this.$refs.tip.getBoundingClientRect();
                    const margin = 8;
                    let left = b.left + b.width / 2 - t.width / 2;
                    left = Math.max(margin, Math.min(left, window.innerWidth - t.width - margin));
                    let top = b.bottom + 6;
                    if (top + t.height > window.innerHeight - margin && b.top - t.height - 6 > margin) {
                        top = b.top - t.height - 6;
                    }
                    this.left = left;
                    this.top = top;
                }));
            },
            show() { this.open = true; this.place(); },
        }"
        @keydown.escape.window="open = false"
        @click.outside="open = false"
        @scroll.window="open = false"
        @resize.window="open = false"
        @pointerenter="if ($event.pointerType === 'mouse') show()"
        @pointerleave="if ($event.pointerType === 'mouse') open = false"
        {{ $attributes->merge(['class' => 'inline-flex align-middle ml-1 normal-case tracking-normal font-normal']) }}
    >
        <button
            type="button"
            x-ref="btn"
            aria-describedby="{{ $tipId }}"
            aria-label="{{ __('common.help') }}"
            :aria-expanded="open.toString()"
            @click.prevent.stop="$event.pointerType === 'mouse' || ! open ? show() : (open = false)"
            @focus="if ($el.matches(':focus-visible')) show()"
            @blur="open = false"
            class="inline-flex h-4 w-4 items-center justify-center rounded-full text-gray-400 hover:text-indigo-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 dark:text-gray-500 dark:hover:text-indigo-300"
        >
            <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2v-3a1 1 0 00-1-1H9z" clip-rule="evenodd" />
            </svg>
        </button>
        <span
            id="{{ $tipId }}"
            role="tooltip"
            x-ref="tip"
            x-show="open"
            x-cloak
            style="display: none; position: fixed;"
            :style="'position: fixed; top: ' + top + 'px; left: ' + left + 'px;'"
            class="z-50 w-64 max-w-[calc(100vw-1rem)] whitespace-normal break-words rounded-md bg-gray-900 px-3 py-2 text-left text-xs font-normal normal-case leading-snug tracking-normal text-white shadow-lg ring-1 ring-black/10 dark:bg-gray-100 dark:text-gray-900"
        >{{ $text }}</span>
    </span>
@endif
