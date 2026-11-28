<div>
    @if ($steps !== [])
        <div wire:ignore x-cloak
            x-data="{
                steps: {{ \Illuminate\Support\Js::from($steps) }},
                open: false,
                i: 0,
                pos: '',
                marked: null,
                init() {
                    if (@js($autostart)) {
                        this.i = Math.min(Number(sessionStorage.getItem('olym-tour-step') || 0), this.steps.length - 1);
                        this.show();
                    }
                    window.addEventListener('resize', () => this.open && this.place());
                    window.addEventListener('scroll', () => this.open && this.place(), true);
                },
                target() {
                    for (const s of this.steps[this.i].targets) {
                        for (const el of document.querySelectorAll(s)) {
                            if (el.getClientRects().length > 0) return el;
                        }
                    }
                    return null;
                },
                show() {
                    this.open = true;
                    this.mark();
                    this.$nextTick(() => { this.place(); this.$refs.next.focus({ preventScroll: true }); });
                },
                mark() {
                    this.unmark();
                    const t = this.target();
                    if (!t) return;
                    t.scrollIntoView({ block: 'nearest', inline: 'nearest' });
                    this.marked = { el: t, outline: t.style.outline, offset: t.style.outlineOffset };
                    t.style.outline = '3px solid #6366f1';
                    t.style.outlineOffset = '3px';
                },
                unmark() {
                    if (this.marked) {
                        this.marked.el.style.outline = this.marked.outline;
                        this.marked.el.style.outlineOffset = this.marked.offset;
                        this.marked = null;
                    }
                },
                place() {
                    if (window.innerWidth < 640) { this.pos = 'left:.5rem;right:.5rem;bottom:.5rem'; return; }
                    const t = this.target();
                    if (!t) { this.pos = 'top:5rem;right:1.5rem;width:20rem'; return; }
                    const r = t.getBoundingClientRect(), w = 320;
                    const left = Math.min(Math.max(8, r.left), window.innerWidth - w - 8);
                    const top = Math.max(8, Math.min(r.bottom + 12, window.innerHeight - 240));
                    this.pos = `top:${top}px;left:${left}px;width:${w}px`;
                },
                go(n) {
                    this.i = Math.max(0, Math.min(this.steps.length - 1, n));
                    sessionStorage.setItem('olym-tour-step', this.i);
                    this.mark();
                    this.$nextTick(() => { this.place(); this.$refs.next.focus({ preventScroll: true }); });
                },
                next() { this.i >= this.steps.length - 1 ? this.finish() : this.go(this.i + 1); },
                finish() {
                    this.open = false;
                    this.unmark();
                    sessionStorage.removeItem('olym-tour-step');
                    $wire.complete();
                },
                async restart() {
                    await $wire.restart();
                    this.i = 0;
                    sessionStorage.setItem('olym-tour-step', 0);
                    this.show();
                },
                key(e) {
                    if (!this.open) return;
                    if (e.key === 'Escape') { this.finish(); return; }
                    const typing = e.target.closest && e.target.closest('input, textarea, select, [contenteditable=true]');
                    if (typing) return;
                    if (e.key === 'ArrowRight') { e.preventDefault(); this.next(); }
                    if (e.key === 'ArrowLeft') { e.preventDefault(); this.go(this.i - 1); }
                },
            }"
            @tour-restart.window="restart()"
            @keydown.window="key($event)">
            <div x-show="open" x-cloak style="display: none;" :style="pos" role="dialog" aria-modal="false"
                aria-labelledby="tour-title" aria-describedby="tour-body"
                class="fixed z-[60] max-w-[calc(100vw-1rem)] rounded-lg border border-gray-200 bg-white p-4 text-sm text-gray-800 shadow-xl dark:border-gray-600 dark:bg-gray-800 dark:text-gray-100">
                <button type="button" @click="finish()" aria-label="{{ __('nav.skip_tour') }}" class="absolute right-2 top-2 rounded px-1.5 text-lg leading-none text-gray-500 hover:text-gray-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 dark:text-gray-400">&times;</button>
                <p class="text-xs text-gray-500 dark:text-gray-400" aria-live="polite">
                    {{ __('nav.step') }} <span x-text="i + 1"></span> {{ __('nav.of') }} <span x-text="steps.length"></span>
                </p>
                <h2 id="tour-title" class="mt-1 text-base font-semibold" x-text="steps[i].title"></h2>
                <p id="tour-body" class="mt-1 text-gray-600 dark:text-gray-300" x-text="steps[i].body"></p>
                <div class="mt-3 flex items-center justify-between gap-2">
                    <button type="button" @click="finish()" class="rounded px-2 py-1 text-gray-500 underline hover:text-gray-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 dark:text-gray-400">{{ __('nav.skip_tour') }}</button>
                    <div class="flex gap-2">
                        <button type="button" @click="go(i - 1)" :disabled="i === 0"
                            class="rounded border border-gray-300 px-3 py-1 hover:bg-gray-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 disabled:opacity-40 dark:border-gray-600 dark:hover:bg-gray-700">{{ __('nav.back') }}</button>
                        <button type="button" x-ref="next" @click="next()"
                            class="rounded bg-indigo-600 px-3 py-1 font-semibold text-white hover:bg-indigo-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2"
                            x-text="i === steps.length - 1 ? '{{ __('nav.done') }}' : '{{ __('nav.next') }}'"></button>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>
